<?php

namespace Tests\Unit;

use App\Models\User;
use App\Services\WorkOrder\PantheonRemainderGateway;
use App\Services\WorkOrder\WorkOrderRemainderService;
use App\Services\WorkOrder\WorkOrderScrapStore;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class WorkOrderRemainderTest extends TestCase
{
    private const KEY = '2660000999019';
    private string $directory;
    private WorkOrderScrapStore $store;
    private WorkOrderRemainderService $service;
    private $gateway;
    private array $sources;
    private array $documents = [];
    private int $posts = 0;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp(); $this->directory = sys_get_temp_dir() . '/enalog-remainder-' . Str::uuid();
        $this->store = new WorkOrderScrapStore($this->directory);
        $this->gateway = Mockery::mock(PantheonRemainderGateway::class);
        $db = Mockery::mock(ConnectionInterface::class); $db->shouldReceive('transaction')->andReturnUsing(fn ($callback) => $callback());
        $this->gateway->shouldReceive('connection')->andReturn($db); $this->gateway->shouldReceive('order')->andReturn(['acKey' => self::KEY]);
        $this->gateway->shouldReceive('wip')->andReturn('WIP'); $this->gateway->shouldReceive('destination')->andReturn('Skladište viškova');
        $this->sources = [$this->source(1, '2005')];
        $this->gateway->shouldReceive('sources')->andReturnUsing(fn () => $this->sources);
        $this->gateway->shouldReceive('findReturnDocument')->andReturnUsing(fn ($key, $id) => $this->documents[$id] ?? null);
        $this->gateway->shouldReceive('postWipReturn')->andReturnUsing(function ($order, $source, $record) {
            $this->posts++; return $this->documents[$record['id']] = ['key' => '261U0000000' . $this->posts, 'number' => '26-1U00-' . $this->posts,
                'type' => '1U00', 'code' => 'MAT', 'quantity' => $record['quantity'], 'value' => bcmul($record['quantity'], '5', 6)];
        })->byDefault();
        $this->service = new WorkOrderRemainderService($this->store, $this->gateway);
        $this->admin = new User(['role' => 'admin', 'name' => 'Admin']); $this->admin->id = 1;
    }
    protected function tearDown(): void { File::deleteDirectory($this->directory); parent::tearDown(); }
    private function source(int $id, string $type): array { return ['id' => $id, 'document_type' => $type, 'document_date' => '2000-01-01', 'code' => 'MAT', 'unit' => 'KG',
        'quantity' => '20.000000', 'price' => '5.000000', 'currency' => 'KM', 'receiver' => $type === '2005' ? 'WIP' : 'Kupac',
        'receiver_stock' => $type === '2005' ? 'Y' : 'N', 'issuer_stock' => 'Y', 'material_item_ids' => [2]]; }
    private function act(string $action, array $data): array { return $this->service->act(self::KEY, $action, $data + ['request_id' => (string) Str::uuid()], $this->admin); }
    private function report(string $qty = '4', int $source = 1): string { return $this->act('report', ['source_item_id' => $source, 'quantity' => $qty, 'dimensions' => '500 x 100 x 20 mm', 'reason' => 'Upotrebljivi ostatak'])['remainder_id']; }
    private function confirm(string $id): void { $this->act('confirm', ['remainder_id' => $id, 'date' => now()->timezone('Europe/Sarajevo')->toDateString()]); }

    public function test_wip_return_is_reserved_physically_confirmed_and_posted_once(): void
    {
        $id = $this->report(); $this->assertSame('16.000000', $this->service->show(self::KEY)['sources'][0]['available_quantity']);
        $this->confirm($id); $data = ['request_id' => (string) Str::uuid(), 'remainder_id' => $id];
        $first = $this->act('post', $data); $this->assertSame($first, $this->act('post', $data));
        $this->assertSame(1, $this->posts); $this->assertSame('posted', $this->store->read(self::KEY)['remainders'][$id]['status']);
        $this->assertSame('20.000000', $first['document']['value']);
    }

    public function test_issued_material_waits_for_confirmed_correction_and_never_posts_1u00(): void
    {
        $this->sources[] = $this->source(2, '6400');
        $this->assertSame('0.000000', $this->service->show(self::KEY)['sources'][0]['available_quantity']);
        $id = $this->report('4', 2); $this->confirm($id);
        $this->assertSame('awaiting_correction', $this->store->read(self::KEY)['remainders'][$id]['status']);
        try { $this->act('post', ['remainder_id' => $id]); $this->fail('Unapproved correction was posted'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertSame(0, $this->posts);
    }

    public function test_failed_post_preserves_the_prior_physical_confirmation(): void
    {
        $id = $this->report(); $this->confirm($id);
        $this->gateway->shouldReceive('postWipReturn')->andThrow(new RuntimeException('Nedovoljna vrijednost zalihe.'));
        try { $this->act('post', ['remainder_id' => $id]); $this->fail('Bad stock valuation accepted'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $entry = $this->store->read(self::KEY)['remainders'][$id];
        $this->assertNotNull($entry['received']); $this->assertSame('received', $entry['status']); $this->assertNull($entry['document']);
    }

    public function test_retry_repairs_file_ahead_of_failed_sql_commit_without_another_return_request(): void
    {
        $id = $this->report(); $this->confirm($id); $data = ['request_id' => (string) Str::uuid(), 'remainder_id' => $id];
        $this->act('post', $data); $this->documents = []; // SQL transaction rolled back, private ledger survived.
        $repaired = $this->act('post', $data);
        $this->assertSame(2, $this->posts); $this->assertCount(1, $this->store->read(self::KEY)['remainders']);
        $this->assertSame($repaired['document'], $this->store->read(self::KEY)['remainders'][$id]['document']);
    }

    public function test_pending_requests_cannot_reserve_the_same_source_quantity_twice(): void
    {
        $this->report('12');
        try { $this->report('9'); $this->fail('Over-reservation accepted'); }
        catch (RuntimeException $exception) { $this->assertNotEmpty($exception->getMessage()); }
        $this->assertCount(1, $this->store->read(self::KEY)['remainders']);
    }

    public function test_source_issued_after_request_keeps_physical_fact_but_requires_correction(): void
    {
        $id = $this->report(); $this->sources[] = $this->source(2, '6400'); $this->confirm($id);
        $entry = $this->store->read(self::KEY)['remainders'][$id];
        $this->assertNotNull($entry['received']); $this->assertSame('awaiting_correction', $entry['status']);
    }

    public function test_cancelling_an_unconfirmed_request_releases_its_quantity(): void
    {
        $id = $this->report(); $this->act('cancel', ['remainder_id' => $id, 'reason' => 'Pogrešna količina']);
        $this->assertSame('20.000000', $this->service->show(self::KEY)['sources'][0]['available_quantity']);
        $this->assertSame('cancelled', $this->store->read(self::KEY)['remainders'][$id]['status']);
    }
}
