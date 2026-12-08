<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Procurement\ProcurementCalculator;
use App\Services\Procurement\ProcurementService;
use App\Services\Procurement\ProcurementSource;
use App\Services\Procurement\ProcurementStore;
use App\Support\AiTokenNavbarCounter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class ProcurementTest extends TestCase
{
    private string $directory;
    private ProcurementStore $store;
    private ProcurementService $service;
    private array $sources;

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\URL::forceRootUrl('http://localhost');
        \Carbon\CarbonImmutable::setTestNow(\Carbon\CarbonImmutable::parse('2026-10-27 12:00:00', 'Europe/Sarajevo'));
        $this->directory = sys_get_temp_dir() . '/trendy-procurement-' . bin2hex(random_bytes(8));
        $this->store = new ProcurementStore($this->directory);
        $this->sources = [
            'source-a'=>['id'=>'source-a', 'work_order'=>'RN-1', 'work_order_key'=>'key-1', 'item_qid'=>'101','item_no'=>'1','variant'=>'0','material'=>'STEEL','name'=>'Čelik','dimensions'=>'20x30x40','required'=>'10','unit'=>'KG','vat_rate'=>'17','supplier'=>'Dobavljač','links'=>[['order_key'=>'order-1','order_number'=>'N-1','position'=>'2']]],
            'source-b'=>['id'=>'source-b', 'work_order'=>'RN-1', 'work_order_key'=>'key-1', 'item_qid'=>'102','item_no'=>'2','variant'=>'0','material'=>'STEEL','name'=>'Čelik','dimensions'=>'50x60x70','required'=>'3','unit'=>'KG','vat_rate'=>'0','supplier'=>'Dobavljač','links'=>[['order_key'=>'order-1','order_number'=>'N-1','position'=>'2']]],
        ];
        $source = $this->mock(ProcurementSource::class);
        $source->shouldReceive('validSupplier')->andReturnUsing(fn ($name) => $name === 'Dobavljač');
        $source->shouldReceive('selected')->andReturnUsing(function ($ids) {
            $rows = [];
            foreach (array_unique($ids) as $id) {
                if (!isset($this->sources[$id])) throw new InvalidArgumentException('Izvor ne postoji.');
                $rows[$id] = $this->sources[$id];
            }
            return $rows;
        });
        $source->shouldReceive('suppliers')->andReturn(['Dobavljač']);
        $source->shouldReceive('supplierDetails')->andReturn(['name'=>'Dobavljač','jib'=>'4218466780006','vat'=>'218466780006','address'=>'Sarajevska 17','postal_line'=>'74203 Doboj Jug','country'=>'Bosna i Hercegovina','phone'=>'+387 32 123 456']);
        $source->shouldReceive('stock')->andReturn(['STEEL'=>'24.500000']);
        $source->shouldReceive('catalog')->andReturn([]);
        $source->shouldReceive('requirementCount')->byDefault()->andReturn(0);
        $source->shouldReceive('releases')->andReturn([]);
        $source->shouldReceive('warehouses')->andReturn(['Sirovine']);
        $source->shouldReceive('validWarehouse')->andReturnUsing(fn($name)=>$name==='Sirovine');
        $this->app->instance(ProcurementStore::class, $this->store);
        $this->service = new ProcurementService($this->store, $source, new ProcurementCalculator());
        $this->app->instance(ProcurementService::class, $this->service);
        $this->app->instance(\App\Services\Procurement\ProcurementGateway::class, new \App\Services\Procurement\UnconfiguredPantheonProcurementGateway());
        $this->mock(AiTokenNavbarCounter::class)->shouldReceive('currentMonthTotal')->andReturn(0);
        // Any unexpected database use in this suite fails rather than reaching an ERP.
        DB::shouldReceive('connection')->andThrow(new \RuntimeException('Database access is forbidden in procurement workflow tests.'));
    }

    protected function tearDown(): void
    {
        \Carbon\CarbonImmutable::setTestNow();
        foreach (glob($this->directory . '/registry/*') ?: [] as $file) unlink($file);
        if (is_dir($this->directory . '/registry')) rmdir($this->directory . '/registry');
        foreach (glob($this->directory . '/*') ?: [] as $file) unlink($file);
        if (is_dir($this->directory)) rmdir($this->directory);
        parent::tearDown();
    }

    private function payload(bool $multiple = true): array
    {
        $items = [['source_id'=>'source-a','quantity'=>'10','price'=>'2.50','vat_rate'=>'17']];
        if ($multiple) $items[] = ['source_id'=>'source-b','quantity'=>'3','price'=>'1','vat_rate'=>'0'];
        return ['submission'=>(string) Str::uuid(), 'supplier'=>'Dobavljač','deadline'=>'2026-10-26','items'=>$items];
    }

    private function login(string $role = 'admin'): void
    {
        $user = new User(['name'=>'Test','role'=>$role]);
        $user->id = 77;
        $this->actingAs($user);
    }

    public function test_multi_item_creation_recalculates_and_preserves_exact_source_links(): void
    {
        $data = $this->payload();
        $data['totals'] = ['gross'=>'0'];
        $purchase = $this->service->create($data, 77);
        $this->assertCount(2, $purchase['items']);
        $this->assertSame('101', $purchase['items'][0]['source']['item_qid']);
        $this->assertSame('102', $purchase['items'][1]['source']['item_qid']);
        $this->assertSame('2', $purchase['items'][1]['source']['links'][0]['position']);
        $this->assertSame(['quantity'=>'13.000000','net'=>'28.00','vat'=>'4.25','gross'=>'32.25'], $purchase['totals']);
        $this->assertSame($purchase, $this->service->create($data, 77));
        $this->assertCount(1, (new ProcurementStore($this->directory))->all());
    }

    public function test_different_submissions_cannot_duplicate_a_reserved_source(): void
    {
        $this->service->create($this->payload(false), 77);
        $this->expectException(InvalidArgumentException::class);
        $this->service->create($this->payload(false), 88);
    }

    public function test_missing_supplier_source_and_duplicate_lines_do_not_commit(): void
    {
        foreach (['supplier','source','duplicate'] as $case) {
            $data = $this->payload();
            if ($case==='supplier') $data['supplier'] = 'Nepostojeći';
            if ($case==='source') $data['items'][0]['source_id'] = 'missing';
            if ($case==='duplicate') $data['items'][1]['source_id'] = 'source-a';
            try { $this->service->create($data, 77); $this->fail('Invalid purchase accepted.'); }
            catch (InvalidArgumentException $expected) { $this->assertSame([], $this->store->all()); }
        }
    }

    public function test_partial_and_complete_receipts_are_independent_of_sync(): void
    {
        $purchase = $this->service->create($this->payload(), 77);
        $partial = $this->service->receive($purchase['id'], ['4','0'], 'PR-1', 77);
        $this->assertSame('partial', (new ProcurementCalculator())->deliveryStatus($partial));
        $this->assertCount(1, $partial['receipts']);
        $again = $this->service->receive($purchase['id'], ['4','0'], 'PR-1', 77);
        $this->assertCount(1, $again['receipts']);
        $completed = $this->service->receive($purchase['id'], ['10','3'], 'PR-2', 77);
        $this->assertSame('delivered', (new ProcurementCalculator())->deliveryStatus($completed));
        $this->assertSame(0, (new ProcurementCalculator())->deadline($completed)['days']);
        $this->assertSame('pending', $completed['sync_status']);
    }

    public function test_invalid_receipts_are_atomic_and_do_not_allow_reduction_overreceipt_or_reused_reference(): void
    {
        $purchase = $this->service->create($this->payload(), 77);
        $saved = $this->service->receive($purchase['id'], ['4','1'], 'PR-1', 77);
        foreach ([['5','4'], ['3','1'], ['5','2']] as $quantities) {
            try { $this->service->receive($purchase['id'], $quantities, 'PR-1', 77); $this->fail('Invalid receipt accepted.'); }
            catch (InvalidArgumentException $expected) { $this->assertSame($saved, $this->service->find($purchase['id'])); }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->service->cancel($purchase['id'], 77);
    }

    public function test_cancel_releases_reservation_and_cancelled_purchase_cannot_receive(): void
    {
        $purchase = $this->service->create($this->payload(false), 77);
        $cancelled = $this->service->cancel($purchase['id'], 77);
        $this->assertSame('cancelled', (new ProcurementCalculator())->deliveryStatus($cancelled));
        $this->assertSame([], $this->service->reserved());
        $this->service->create($this->payload(false), 77);
        $this->assertCount(2, $this->service->all());
        $this->expectException(InvalidArgumentException::class);
        $this->service->receive($purchase['id'], ['1'], 'PR-1', 77);
    }

    public function test_blocked_sync_is_logged_retryable_and_never_claims_success_or_creates_erp_documents(): void
    {
        Log::spy();
        $purchase = $this->service->create($this->payload(false), 77);
        $this->service->sync($purchase['id'], 77);
        $retry = $this->service->sync($purchase['id'], 77);
        $this->assertSame('blocked', $retry['sync_status']);
        $this->assertSame(2, $retry['sync_attempts']);
        $this->assertNull($retry['pantheon_key']);
        $this->assertNull($retry['pantheon_number']);
        $this->assertSame('0.000000', $retry['items'][0]['received']);
        $this->assertCount(1, $this->service->all());
        Log::shouldHaveReceived('warning')->twice();
    }

    public function test_failed_mutation_and_corrupt_ledger_preserve_original_file(): void
    {
        $purchase = $this->service->create($this->payload(false), 77);
        try {
            $this->store->update(function (&$rows) { $rows = []; throw new \RuntimeException('Write failed'); });
        } catch (\RuntimeException $expected) { $this->assertSame([$purchase], $this->store->all()); }
        file_put_contents($this->directory . '/ledger.json', '{broken');
        try { $this->service->create($this->payload(false), 77); $this->fail('Corrupt ledger accepted.'); }
        catch (\JsonException $expected) { $this->assertSame('{broken', file_get_contents($this->directory . '/ledger.json')); }
    }

    public function test_http_permissions_validation_creation_and_detail_rendering(): void
    {
        $this->get('/app/procurement')->assertRedirect();
        $this->login('user');
        $this->get('/app/procurement')->assertForbidden();
        $this->post('/app/procurement', $this->payload())->assertForbidden();
        $this->login();
        $this->post('/app/procurement', array_replace($this->payload(), ['deadline'=>'']))->assertSessionHasErrors('deadline');
        $response = $this->post('/app/procurement', $this->payload());
        $purchase = $this->store->all()[0];
        $response->assertRedirect(route('app-procurement-show', $purchase['id']));
        $this->get('/app/procurement/' . $purchase['id'])->assertOk()->assertSee('32,25')->assertSee('20x30x40');
        $this->get('/app/procurement/' . Str::uuid())->assertNotFound();
    }

    public function test_index_search_late_delivery_and_sync_filters(): void
    {
        $this->login();
        $purchase = $this->service->create($this->payload(false), 77);
        $this->get('/app/procurement?q=RN-1&late=1&sync=pending')->assertOk()->assertSee($purchase['number']);
        $this->get('/app/procurement?q=missing')->assertOk()->assertDontSee($purchase['number']);
        $this->get('/app/procurement?status=delivered')->assertOk()->assertDontSee($purchase['number']);
        $this->service->receive($purchase['id'], ['10'], 'PR-1', 77);
        $this->get('/app/procurement?late=1')->assertOk()->assertDontSee($purchase['number']);
        $this->get('/app/procurement?status=delivered')->assertOk()->assertSee($purchase['number']);
    }

    public function test_creation_form_can_be_reopened_after_backend_validation_error(): void
    {
        $this->login();
        $this->post('/app/procurement/create', ['selected'=>['source-a','source-b']])->assertRedirect(route('app-procurement-create-form'));
        $this->get('/app/procurement/create')->assertOk()->assertSee('20x30x40')->assertSee('50x60x70');
        $this->from('/app/procurement/create')->post('/app/procurement', array_replace($this->payload(), ['supplier'=>'missing']))->assertRedirect('/app/procurement/create')->assertSessionHasErrors('procurement');
        $this->get('/app/procurement/create')->assertOk()->assertSee('missing');
    }

    public function test_creation_suggests_editable_price_without_single_allocation_details_and_keeps_manual_changes(): void
    {
        $this->sources['source-a']['price']='2.450000';
        $this->login();
        $this->post('/app/procurement/create',['selected'=>['source-a']])->assertRedirect();
        $response=$this->get('/app/procurement/create');
        $response->assertOk()->assertDontSee('Raspodjela:')->assertDontSee('Količina se mijenja kroz raspodjelu');
        $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//input[@data-field="price" and @value="2.450000" and not(@readonly)]')->length);
        $this->assertSame(1,$xpath->query('//input[@data-field="quantity" and not(@readonly)]')->length);
        $this->assertSame(1,$xpath->query('//input[@type="hidden" and @data-single-allocation]')->length);
        $data=$this->payload(false);$data['items'][0]['price']='7.25';$data['items'][0]['quantity']='4';
        $this->post('/app/procurement',$data)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('7.250000',$this->service->all()[0]['items'][0]['price']);
        $this->assertSame('4.000000',$this->service->all()[0]['items'][0]['quantity']);
    }

    public function test_custom_role_requires_explicit_procurement_permission(): void
    {
        $roles = $this->mock(\App\Support\CustomRoles::class);
        $roles->shouldReceive('find')->with('buyer')->andReturn(['slugs'=>['app-procurement']]);
        $roles->shouldReceive('find')->with('unrelated')->andReturn(['slugs'=>['app-stock']]);
        $this->login('buyer');
        $this->get('/app/procurement')->assertOk()->assertSee('Nabavke sirovina');
        $this->login('unrelated');
        $this->get('/app/procurement')->assertForbidden();
        $this->post('/app/procurement/unknown/sync')->assertForbidden();
    }

    public function test_stale_selection_returns_to_materials_instead_of_redirecting_back_to_the_form(): void
    {
        $this->login();
        $this->post('/app/procurement/create', ['selected'=>['source-a']]);
        $this->service->create($this->payload(false), 77);
        $this->get('/app/procurement/create')->assertRedirect(route('app-procurement-materials'))->assertSessionHasErrors('selected');
    }

    public function test_covered_selection_is_removed_and_remaining_selection_can_open_form(): void
    {
        $this->login();
        $this->service->create($this->payload(false),77);
        $this->post('/app/procurement/create',['selected'=>['source-a','source-b']])->assertRedirect();
        $this->get('/app/procurement/create')->assertRedirect(route('app-procurement-materials'))
            ->assertSessionHasErrors('selected')->assertSessionHas('procurement_selected',['source-b']);
        $this->post('/app/procurement/create',['from_session'=>1])->assertRedirect();
        $this->get('/app/procurement/create')->assertOk()->assertSee('50x60x70')->assertDontSee('20x30x40');
    }

    public function test_zero_remaining_rn_can_be_selected_without_erasing_session_selection(): void
    {
        $this->login();
        $row=$this->sources['source-a']+['required_date'=>'2026-10-27','ordered'=>'10','received'=>'0','remaining'=>'0','missing'=>'10','purchases'=>[],'suppliers'=>[],'late'=>false,'state'=>'ordered'];
        app(ProcurementSource::class)->shouldReceive('requirements')->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$row]),1,40));
        $response=$this->withSession(['procurement_selected'=>['source-a','source-b']])->get('/app/procurement/materials');
        $response->assertOk()->assertSessionHas('procurement_selected',['source-a','source-b'])->assertSee('Naruči materijal');
        $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//input[contains(@class,"requirement-select") and not(@disabled)]')->length);
    }

    public function test_partial_procurement_preserves_remaining_requirement_and_blocks_overordering(): void
    {
        $first=$this->payload(false);$first['items'][0]['quantity']='4';
        $this->service->create($first,77);
        $second=$this->payload(false);$second['items'][0]['quantity']='6';
        $this->service->create($second,77);
        $this->assertSame('10.000000',$this->service->progress()['source-a']['ordered']);
        $this->assertCount(2,$this->service->all());
        $this->expectException(InvalidArgumentException::class);
        $this->service->create($this->payload(false),77);
    }

    public function test_compatible_requirements_combine_with_allocations_and_discount(): void
    {
        $this->sources['source-b']['dimensions']='20x30x40';$this->sources['source-b']['vat_rate']='17';$this->sources['source-b']['work_order']='RN-2';
        $data=$this->payload(false);
        $data['items']=[['quantity'=>'9','price'=>'2','vat_rate'=>'17','discount_rate'=>'10','allocations'=>[['source_id'=>'source-a','quantity'=>'6'],['source_id'=>'source-b','quantity'=>'3']]]];
        $purchase=$this->service->create($data,77);
        $this->assertCount(1,$purchase['items']);$this->assertCount(2,$purchase['items'][0]['allocations']);
        $this->assertSame('18.95',$purchase['totals']['gross']);$this->assertSame('1.80',$purchase['items'][0]['discount']);
        $this->assertSame('6.000000',$this->service->progress()['source-a']['ordered']);
    }

    public function test_different_dimensions_and_units_cannot_be_combined(): void
    {
        foreach (['dimensions','unit'] as $field) {
            $this->sources['source-b']['dimensions']=$field==='dimensions'?'different':'20x30x40';
            $this->sources['source-b']['vat_rate']='17';$this->sources['source-b']['unit']=$field==='unit'?'KOM':'KG';
            $data=$this->payload(false);$data['items']=[['quantity'=>'2','price'=>'1','vat_rate'=>'17','allocations'=>[['source_id'=>'source-a','quantity'=>'1'],['source_id'=>'source-b','quantity'=>'1']]]];
            try{$this->service->create($data,77);$this->fail('Incompatible allocation accepted.');}catch(InvalidArgumentException $expected){$this->assertSame([],$this->service->all());}
        }
    }

    public function test_source_unit_is_preserved_and_weight_is_separate(): void
    {
        $this->sources['source-a']['unit']='KOM';$data=$this->payload(false);$data['items'][0]['quantity']='2';$data['items'][0]['weight']='7.5';
        $purchase=$this->service->create($data,77);
        $this->assertSame('KOM',$purchase['items'][0]['unit']);$this->assertSame('2.000000',$purchase['items'][0]['quantity']);$this->assertSame('7.500000',$purchase['items'][0]['weight']);
        $this->assertSame('2.000000',$this->service->progress()['source-a']['ordered']);
    }

    private function receivingPayload(): array
    {
        return ['submission'=>(string)Str::uuid(),'reference'=>'PR-1','warehouse'=>'Sirovine','received_date'=>'2026-10-27','quantities'=>['4'],'rejected'=>['1'],'notes'=>'Pregledano'];
    }

    public function test_receiving_events_are_idempotent_and_keep_accepted_rejected_and_warehouse(): void
    {
        $purchase=$this->service->create($this->payload(false),77);$data=$this->receivingPayload();
        $received=$this->service->receiveEvent($purchase['id'],$data,77);
        $repeat=$this->service->receiveEvent($purchase['id'],$data,77);
        $this->assertCount(1,$repeat['receipts']);$this->assertSame('4.000000',$repeat['items'][0]['received']);
        $this->assertSame('Sirovine',$received['receipts'][0]['warehouse']);$this->assertSame(['1.000000'],$received['receipts'][0]['rejected']);
        $this->assertSame('4.000000',$this->service->progress()['source-a']['received']);
        $data['submission']=(string)Str::uuid();$data['reference']='PR-2';$data['quantities']=['6'];$data['rejected']=['0'];
        $complete=$this->service->receiveEvent($purchase['id'],$data,77);$this->assertSame('delivered',(new ProcurementCalculator())->deliveryStatus($complete));
    }

    public function test_receiving_rejects_unknown_warehouse_overdelivery_and_future_date(): void
    {
        $purchase=$this->service->create($this->payload(false),77);
        foreach (['warehouse','overdelivery','future'] as $case) {
            $data=$this->receivingPayload();if($case==='warehouse')$data['warehouse']='Unknown';if($case==='overdelivery')$data['quantities']=['11'];if($case==='future')$data['received_date']='2026-10-28';
            try{$this->service->receiveEvent($purchase['id'],$data,77);$this->fail('Invalid receiving accepted.');}catch(InvalidArgumentException $expected){$this->assertSame([],$this->service->find($purchase['id'])['receipts']);}
        }
    }

    public function test_qr_lookup_only_opens_receiving_and_labels_have_stable_distinct_references(): void
    {
        $this->login();$purchase=$this->service->create($this->payload(),77);
        $this->get(route('app-procurement-receive-form',['id'=>$purchase['id'],'line'=>$purchase['items'][0]['id']]))->assertOk()->assertSee('Potvrdi stvarni prijem');
        $this->assertSame([],$this->service->find($purchase['id'])['receipts']);
        $labels=$this->get(route('app-procurement-labels',['orders'=>[$purchase['id']]]));$labels->assertOk()->assertSee($purchase['items'][0]['id'])->assertSee($purchase['items'][1]['id'])->assertSee('2 kolone × 5 redova')->assertDontSee('Početno mjesto')->assertDontSee('Širina etikete');if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/labels.html',$labels->getContent());
        $this->get(route('app-procurement-receive-form',['id'=>$purchase['id'],'line'=>(string)Str::uuid()]))->assertNotFound();
    }

    public function test_supplier_isolation_projection_delay_and_backend_route_restriction(): void
    {
        $purchase=$this->service->create($this->payload(false),77);
        $otherData=$this->payload(false);$otherData['items'][0]['source_id']='source-b';$otherData['items'][0]['quantity']='3';
        $other=$this->service->create($otherData,77);$this->service->change($other['id'],function(&$row){$row['supplier']='Other';});
        $access=app(\App\Services\Procurement\ProcurementAccess::class);$access->bind(77,'Dobavljač','contact@example.test',1);
        $this->login('supplier');
        $this->get('/supplier/procurement')->assertOk()->assertSee($purchase['number'])->assertDontSee($other['number'])
            ->assertSee('main-menu-navigation')->assertSee('Moje narudžbenice')->assertSee('Neisporučene narudžbenice')
            ->assertDontSee('href="http://localhost/app/procurement/materials"', false)
            ->assertDontSee('href="http://localhost/app/procurement/settings"', false);
        $this->get('/supplier/procurement/'.$purchase['id'])->assertOk()->assertDontSee('RN-1')->assertDontSee('key-1')->assertDontSee('2.500000');
        $this->get('/supplier/procurement/'.$other['id'])->assertNotFound();
        $this->get('/app/procurement')->assertForbidden();$this->get('/app/orders')->assertForbidden();$this->get('/app/user/list')->assertForbidden();
        $this->post('/supplier/procurement/'.$purchase['id'].'/event',['action'=>'delay','line_id'=>$purchase['items'][0]['id'],'expected_date'=>'2026-11-01','reason'=>'Odgođena isporuka'])->assertRedirect();
        $saved=$this->service->find($purchase['id']);$this->assertSame('2026-10-26',$saved['deadline']);$this->assertSame('2026-11-01',$saved['items'][0]['expected_date']);
        $this->assertGreaterThan(0,(new ProcurementCalculator())->deadline($saved)['days']);
        $this->actingAs(auth()->user(),'sanctum')->getJson('/api/work-orders')->assertForbidden();
    }

    public function test_supplier_document_upload_validation_and_download_ownership(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');$purchase=$this->service->create($this->payload(false),77);
        app(\App\Services\Procurement\ProcurementAccess::class)->bind(77,'Dobavljač','contact@example.test',1);$this->login('supplier');
        $url='/supplier/procurement/'.$purchase['id'].'/documents';
        $this->post($url,['type'=>'certificate','file'=>\Illuminate\Http\UploadedFile::fake()->create('bad.exe',1,'application/x-msdownload')])->assertSessionHasErrors('file');
        $this->post($url,['type'=>'certificate','file'=>\Illuminate\Http\UploadedFile::fake()->create('atest.pdf',10,'application/pdf')])->assertRedirect();
        $document=$this->service->find($purchase['id'])['documents'][0];
        $this->get($url.'/'.$document['id'])->assertOk();
        $this->service->change($purchase['id'],function(&$row){$row['documents'][0]['shared']=false;});
        $this->get($url.'/'.$document['id'])->assertNotFound();
    }

    public function test_incoming_inspection_blocks_material_shows_shortage_and_opens_complaint(): void
    {
        // FAZA 3 task 04: 10 kg primljeno, 1 kg oštećen → 9 kg raspoloživo i vidljiv manjak na RN-u.
        $purchase=$this->service->create($this->payload(false),77);
        $data=$this->receivingPayload();$data['quantities']=['10'];$data['rejected']=['0'];
        $this->service->receiveEvent($purchase['id'],$data,77);
        $lineId=$purchase['items'][0]['id'];
        $inspection=['submission'=>(string)Str::uuid(),'line_id'=>$lineId,'quantity'=>'1','reason'=>'damage','note'=>'Udubljenje','complaint'=>true];
        $after=$this->service->inspectIncoming($purchase['id'],$inspection,78,'Kontrolor');
        $repeat=$this->service->inspectIncoming($purchase['id'],$inspection,78,'Kontrolor');
        $this->assertCount(1,$repeat['inspections']);
        $this->assertSame('blocked',$after['inspections'][0]['status']);
        $this->assertSame('1.000000',$this->service->progress()['source-a']['blocked']);
        $this->assertSame('10.000000',$this->service->progress()['source-a']['received']);
        $this->assertCount(1,$after['complaints']);
        $this->assertSame('1.000000',$after['complaints'][0]['rejected']);
        $this->assertSame($after['complaints'][0]['id'],$after['inspections'][0]['complaint_id']);
        $rows=$this->service->inspectionsForWorkOrder('key-1');
        $this->assertCount(1,$rows);$this->assertSame('Oštećenje',$rows[0]['reason_label']);
        $this->assertSame([],$this->service->inspectionsForWorkOrder('key-2'));

        try {
            $this->service->inspectIncoming($purchase['id'],['submission'=>(string)Str::uuid(),'line_id'=>$lineId,'quantity'=>'9.5','reason'=>'material'],78,'Kontrolor');
            $this->fail('Izdvajanje veće od raspoloživog mora biti odbijeno.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('veća od primljene', $exception->getMessage());
        }

        $id=$after['inspections'][0]['id'];
        $released=$this->service->resolveIncoming($purchase['id'],$id,'released','Ispravljeno',78,'Kontrolor');
        $this->assertSame('released',$released['inspections'][0]['status']);
        $this->assertSame('0.000000',$this->service->progress()['source-a']['blocked']);

        $second=$this->service->inspectIncoming($purchase['id'],['submission'=>(string)Str::uuid(),'line_id'=>$lineId,'quantity'=>'2','reason'=>'dimensions'],78,'Kontrolor');
        $this->service->resolveIncoming($purchase['id'],$second['inspections'][1]['id'],'returned','Vraćeno kamionom',78,'Kontrolor');
        $this->assertSame('2.000000',$this->service->progress()['source-a']['returned']);
        $this->expectException(InvalidArgumentException::class);
        $this->service->resolveIncoming($purchase['id'],$second['inspections'][1]['id'],'released','Predomislio se',78,'Kontrolor');
    }

    public function test_complaint_tracks_receipt_and_terminal_resolution(): void
    {
        $purchase=$this->service->create($this->payload(false),77);$received=$this->service->receiveEvent($purchase['id'],$this->receivingPayload(),77);
        $complaint=$this->service->complaint($purchase['id'],['line_id'=>$purchase['items'][0]['id'],'receipt_id'=>$received['receipts'][0]['id'],'type'=>'quality','description'=>'Loš kvalitet','responsible'=>'Test','accepted'=>'4','rejected'=>'1'],77);
        $id=$complaint['complaints'][0]['id'];$resolved=$this->service->resolveComplaint($purchase['id'],$id,'resolved','Zamijenjen materijal',77);
        $this->assertSame('resolved',$resolved['complaints'][0]['status']);$this->assertNotNull($resolved['complaints'][0]['resolved_at']);
        $this->expectException(InvalidArgumentException::class);$this->service->resolveComplaint($purchase['id'],$id,'processing','Ponovo',77);
    }

    public function test_sync_adapter_retries_same_key_and_records_only_confirmed_success(): void
    {
        $purchase=$this->service->create($this->payload(false),77);
        $adapter=new class implements \App\Services\Procurement\ProcurementGateway { public array $keys=[];public function transfer(array $purchase,string $key):array{$this->keys[]=$key;if(count($this->keys)===1)throw new \RuntimeException('ERP unavailable');return ['confirmed'=>true,'key'=>'TEST-0205','number'=>'TEST-1'];} };
        $service=new ProcurementService($this->store,app(ProcurementSource::class),new ProcurementCalculator(),$adapter);
        $this->assertSame('error',$service->sync($purchase['id'],77)['sync_status']);$synced=$service->sync($purchase['id'],77);
        $this->assertSame('synced',$synced['sync_status']);$this->assertSame('TEST-0205',$synced['pantheon_key']);$this->assertSame($adapter->keys[0],$adapter->keys[1]);
        $service->sync($purchase['id'],77);$this->assertCount(2,$adapter->keys);
        $this->expectException(InvalidArgumentException::class);$service->edit($purchase['id'],$this->payload(false),77);
    }

    public function test_full_http_workflow_from_creation_through_supplier_and_receiving(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->login();
        $this->post('/app/procurement',$this->payload(false))->assertRedirect();
        $purchase=$this->service->all()[0];$id=$purchase['id'];
        app(\App\Services\Procurement\ProcurementAccess::class)->bind(77,'Dobavljač','contact@example.test',1);
        $this->get('/app/procurement/'.$id)->assertOk()->assertSee($purchase['number']);
        $this->get('/app/procurement/labels?orders[]='.$id)->assertOk()->assertSee($purchase['items'][0]['id']);
        $this->login('supplier');
        $this->post('/supplier/procurement/'.$id.'/event',['action'=>'confirm'])->assertRedirect();
        $this->post('/supplier/procurement/'.$id.'/event',['action'=>'delay','line_id'=>$purchase['items'][0]['id'],
            'expected_date'=>'2026-11-01','reason'=>'Test najava'])->assertRedirect();
        $this->post('/supplier/procurement/'.$id.'/documents',['type'=>'certificate',
            'file'=>\Illuminate\Http\UploadedFile::fake()->create('test-atest.pdf',10,'application/pdf')])->assertRedirect();
        $this->assertNotEmpty($this->service->find($id)['supplier_confirmed_at']);
        $this->login();
        $receipt=$this->receivingPayload();
        $this->get('/app/procurement/'.$id.'/receive-form?line='.$purchase['items'][0]['id'])->assertOk();
        $this->post('/app/procurement/'.$id.'/receive',$receipt)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/app/procurement/'.$id.'/receive',$receipt)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(1,$this->service->find($id)['receipts']);
        $receipt['submission']=(string)Str::uuid();$receipt['reference']='PR-FINAL';$receipt['quantities']=['6'];$receipt['rejected']=['0'];
        $this->post('/app/procurement/'.$id.'/receive',$receipt)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('delivered',(new ProcurementCalculator())->deliveryStatus($this->service->find($id)));
        $this->login('supplier');
        $this->get('/supplier/procurement/'.$id)->assertOk()->assertSee('test-atest.pdf')->assertSee('10 KG')->assertDontSee('RN-1');
        $this->get('/supplier/procurement?open=1')->assertOk()->assertDontSee($purchase['number']);
    }

    public function test_erp_receipt_failure_keeps_ledger_and_retry_uses_the_same_token(): void
    {
        $purchase=$this->service->create($this->payload(false),77);
        $this->service->change($purchase['id'],function(&$row){$row['pantheon_key']='TEST-ORDER';});
        $gateway=new class implements \App\Services\Procurement\ProcurementGateway, \App\Services\Procurement\ProcurementReceiptGateway {
            public array $keys=[];
            public function transfer(array $purchase,string $key):array{return [];}
            public function receive(array $purchase,array $receipt,string $key):array {
                $this->keys[]=$key;if(count($this->keys)===1)throw new \RuntimeException('Connection lost');
                return ['confirmed'=>true,'key'=>'TEST-RECEIPT','number'=>'TEST-1005'];
            }
        };
        $service=new ProcurementService($this->store,app(ProcurementSource::class),new ProcurementCalculator(),$gateway);
        $data=$this->receivingPayload();
        try{$service->receiveEvent($purchase['id'],$data,77);$this->fail('Unconfirmed receipt accepted.');}
        catch(InvalidArgumentException $expected){$this->assertSame([],$service->find($purchase['id'])['receipts']);$this->assertSame('0.000000',$service->find($purchase['id'])['items'][0]['received']);}
        $saved=$service->receiveEvent($purchase['id'],$data,77);
        $service->receiveEvent($purchase['id'],$data,77);
        $this->assertCount(2,$gateway->keys);$this->assertSame($gateway->keys[0],$gateway->keys[1]);
        $this->assertSame('TEST-1005',$saved['receipts'][0]['pantheon_number']);
    }

    public function test_selection_persists_in_session_and_can_be_cleared(): void
    {
        $this->login();$this->postJson('/app/procurement/selection',['add'=>['source-a']])->assertOk()->assertJson(['count'=>1]);
        $this->postJson('/app/procurement/selection',['add'=>['source-b']])->assertOk()->assertJson(['count'=>2]);
        $this->post('/app/procurement/create',['from_session'=>1])->assertRedirect();$this->get('/app/procurement/create')->assertOk()->assertSee('20x30x40')->assertSee('50x60x70');
        $this->postJson('/app/procurement/selection',['clear'=>true])->assertOk()->assertJson(['count'=>0]);
    }

    public function test_material_table_has_filtered_select_all_and_full_value_tooltips(): void
    {
        $this->login();$row=$this->sources['source-a']+['required_date'=>'2026-10-27','ordered'=>'0','received'=>'0','remaining'=>'10','missing'=>'10','purchases'=>[],'suppliers'=>[],'late'=>false,'state'=>'not_ordered'];
        app(ProcurementSource::class)->shouldReceive('requirements')->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$row]),1,40));
        $response=$this->get('/app/procurement/materials');if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/materials.html',$response->getContent());$response->assertOk()->assertSee('Naruči materijal')->assertSee('24,5')->assertSee('Skladište sirovina')->assertSee('requirement-select')->assertSee('Upit')->assertDontSee('varijanta')->assertDontSee('Radni nalog /')->assertSee('Primijeni filtere')->assertDontSee('id="add-material-order-row"',false);
        $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//table[contains(@class,"procurement-compact")]/thead//input[@type="checkbox" and @id="select-filtered-requirements"]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="material-page-actions"]/button[1][normalize-space(.)="Upit" and contains(@class,"btn-primary")]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="material-page-actions"]/button[2][contains(.,"Naruči materijal") and contains(@class,"btn-primary")]')->length);
        $response->assertDontSee('css/base/plugins/forms/form-select2.css');
        $this->assertSame(1,$xpath->query('//th/a[normalize-space(.)="Poz."]')->length);
        $this->assertSame(1,$xpath->query('//th/a[normalize-space(.)="Radni nalog"]')->length);
        $this->assertGreaterThan(0,$xpath->query('//td[@title="20x30x40"]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="procurement-material-filter-panel" and contains(@class,"d-none")]')->length);
        $this->assertSame(1,$xpath->query('//input[@name="q" and ancestor::*[@id="procurement-material-filter-panel"]]')->length);
        $this->assertSame(1,$xpath->query('//button[@data-filter-toggle="procurement-material-filter-panel" and @aria-expanded="false"]')->length);
        $this->assertSame(0,$xpath->query('//div[@class="d-flex gap-1 mb-2 flex-wrap"]/a[normalize-space(.)="Dobavljači i postavke"]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="main-menu-navigation"]//a[normalize-space(.)="Dobavljači i postavke"]')->length);
        $this->assertStringNotContainsString('padding:.55rem',$response->getContent());
        $this->assertSame(0,$xpath->query('//*[contains(@class,"breadcrumb-right")]//button[@data-bs-toggle="dropdown"]')->length);
        $this->assertStringNotContainsString('>Todo<',$response->getContent());
        $this->assertSame(2,$xpath->query('//*[@id="material-page-actions"]//button[@data-bs-target="#order-material-modal"]')->length);
        $this->assertSame(0,$xpath->query('//*[@id="material-page-actions"]//button[@data-inquiry-preview-url]')->length);
        $response->assertSee('id="preview-material-pdf"',false)->assertSee('Vidi PDF');
        $this->assertSame(0,$xpath->query('//*[@id="procurement-material-list"]//button[@data-bs-target="#order-material-modal"]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="material-table-controls"]//input[@name="q" and @type="search"]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="material-table-controls"]//*[@id="selection-count"]')->length);
        $this->assertSame(2,$xpath->query('//*[@id="material-page-actions"]/button[not(@disabled) and contains(@class,"btn-primary")]')->length);
        $this->assertSame(['source-a'],array_values(session('procurement_filter_snapshots'))[0]['ids']);
        $this->assertSame(4,$xpath->query('//*[@id="material-page-length"]/option')->length);

    }

    public function test_all_procurement_templates_compile_as_valid_php(): void
    {
        foreach(glob(resource_path('views/content/apps/procurement/*.blade.php')) as $file){
            $compiled=app('blade.compiler')->compileString(file_get_contents($file));
            try{eval('if(false){?>'.$compiled.'<?php }');$this->assertTrue(true,basename($file));}catch(\ParseError $exception){$this->fail(basename($file).': '.$exception->getMessage());}
        }
    }

    public function test_viewer_cannot_edit_or_receive_and_receiver_cannot_manage(): void
    {
        $roles=$this->mock(\App\Support\CustomRoles::class);$roles->shouldReceive('find')->with('viewer')->andReturn(['slugs'=>['app-procurement']]);$roles->shouldReceive('find')->with('receiver')->andReturn(['slugs'=>['app-procurement-receive']]);
        $purchase=$this->service->create($this->payload(false),77);$this->login('viewer');
        $this->get('/app/procurement/ordering-options')->assertForbidden();
        $this->get(route('app-procurement-scan',$purchase['id']))->assertForbidden();
        $this->post(route('app-procurement-scan-receive',$purchase['id']))->assertForbidden();
        $this->post('/app/procurement',$this->payload(false))->assertForbidden();$this->get('/app/procurement/'.$purchase['id'].'/receive-form')->assertForbidden();
        $this->login('receiver');$this->get('/app/procurement/'.$purchase['id'].'/receive-form')->assertOk();$this->post('/app/procurement/'.$purchase['id'].'/cancel')->assertForbidden();
    }

    public function test_local_edit_preserves_qr_identity_and_requires_authorization_for_overordering(): void
    {
        $data=$this->payload(false);$data['items'][0]['quantity']='4';$purchase=$this->service->create($data,77);
        $data['items'][0]['quantity']='5';$data['items'][0]['price']='3';$edited=$this->service->edit($purchase['id'],$data,77);
        $this->assertSame($purchase['items'][0]['id'],$edited['items'][0]['id']);$this->assertSame('17.55',$edited['totals']['gross']);
        $data=$this->payload(false);$data['items'][0]['quantity']='6';
        try{$this->service->create($data,77);$this->fail('Overordering accepted without authorization.');}catch(InvalidArgumentException $expected){$this->assertCount(1,$this->service->all());}
        $data['_allow_overorder']=true;$data['override_reason']='Sigurnosna zaliha';$over=$this->service->create($data,77);$this->assertSame('Sigurnosna zaliha',$over['override_reason']);
    }

    public function test_supplier_without_binding_is_denied_and_invalid_erp_confirmation_stays_failed(): void
    {
        $this->login('supplier');$this->get('/supplier/procurement')->assertForbidden();$this->login();
        $purchase=$this->service->create($this->payload(false),77);
        $adapter=new class implements \App\Services\Procurement\ProcurementGateway { public function transfer(array $purchase,string $key):array{return ['confirmed'=>false,'key'=>'fake','number'=>'fake'];} };
        $service=new ProcurementService($this->store,app(ProcurementSource::class),new ProcurementCalculator(),$adapter);$result=$service->sync($purchase['id'],77);
        $this->assertSame('error',$result['sync_status']);$this->assertNull($result['pantheon_key']);$this->assertNull($result['pantheon_number']);
    }

    public function test_receiving_http_cannot_bypass_warehouse_and_date_validation(): void
    {
        $this->login();$purchase=$this->service->create($this->payload(false),77);
        $this->post('/app/procurement/'.$purchase['id'].'/receive',['reference'=>'PR-1','received'=>['10']])->assertSessionHasErrors(['submission','warehouse','received_date','quantities']);
        $this->assertSame([],$this->service->find($purchase['id'])['receipts']);
        $this->post('/app/procurement/'.$purchase['id'].'/receive',$this->receivingPayload())->assertRedirect(route('app-procurement-show',$purchase['id']));
        $this->assertCount(1,$this->service->find($purchase['id'])['receipts']);
    }
    public function test_ordered_dimensions_and_extra_stock_do_not_change_bom_allocations(): void
    {
        $data=$this->payload(false);
        $data['items'][0]=['quantity'=>'15','price'=>'2','vat_rate'=>'17','ordered_dimensions'=>'20x30x1500','pieces'=>'1',
            'allocations'=>[['source_id'=>'source-a','quantity'=>'10']]];
        $purchase=$this->service->create($data,77);
        $this->assertSame('20x30x40',$purchase['items'][0]['source']['dimensions']);
        $this->assertSame('20x30x1500',$purchase['items'][0]['ordered_dimensions']);
        $this->assertSame('15.000000',$purchase['items'][0]['quantity']);
        $this->assertSame('10.000000',$this->service->progress()['source-a']['ordered']);
        $this->assertSame('35.10',$purchase['totals']['gross']);
        $this->login();
        $preview=$this->get(route('app-procurement-print',$purchase['id']));$preview->assertOk()->assertSee('20x30x1500')->assertSee('TrendyCNC.png')->assertSee('4218466780006')->assertSee('218466780006')->assertSee('Sarajevska 17')->assertDontSee('<div class="notice">Naručene sirovine</div>',false);if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/order.html',$preview->getContent());
        $response=$this->get(route('app-procurement-print',['id'=>$purchase['id'],'items'=>1]));
        $response->assertOk()->assertSee('Datum narudžbe')->assertSee('Čeka prijem')->assertSee($purchase['items'][0]['id']);if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/items.html',$response->getContent());
    }

    public function test_catalog_material_can_be_ordered_in_multiple_dimensions_without_a_work_order(): void
    {
        $id='catalog_'.base64_encode('STEEL');
        $this->sources[$id]=$this->sources['source-a'];
        $this->sources[$id]['id']=$id;$this->sources[$id]['required']='0';$this->sources[$id]['stock_order']=true;
        $data=$this->payload(false);
        $data['items']=[['source_id'=>$id,'quantity'=>'5','price'=>'1','vat_rate'=>'17','ordered_dimensions'=>'10x20x100','pieces'=>'4'],
            ['source_id'=>$id,'quantity'=>'7','price'=>'1','vat_rate'=>'17','ordered_dimensions'=>'10x20x200','pieces'=>'6']];
        $purchase=$this->service->create($data,77);
        $this->assertCount(2,$purchase['items']);
        $this->assertNotSame($purchase['items'][0]['id'],$purchase['items'][1]['id']);
        $edited=$this->service->edit($purchase['id'],$data,77);
        $this->assertSame(array_column($purchase['items'],'id'),array_column($edited['items'],'id'));
    }

    public function test_scanned_line_and_order_receive_once_and_update_printed_dates(): void
    {
        config(['procurement.warehouse'=>'Sirovine']);
        $gateway=new class implements \App\Services\Procurement\ProcurementGateway, \App\Services\Procurement\ProcurementReceiptGateway {
            public function transfer(array $purchase,string $idempotencyKey): array { return ['confirmed'=>true,'key'=>'ERP-order','number'=>'020S-1']; }
            public function receive(array $purchase,array $receipt,string $idempotencyKey): array { return ['confirmed'=>true,'key'=>'ERP-receipt','number'=>'1005-1']; }
        };
        $this->app->instance(\App\Services\Procurement\ProcurementGateway::class,$gateway);
        $purchase=$this->service->create($this->payload(),77);$this->login();
        $line=$purchase['items'][0]['id'];
        $this->get(route('app-procurement-scan',['id'=>$purchase['id'],'line'=>$line]))->assertOk();
        $this->assertCount(0,$this->service->find($purchase['id'])['receipts']);
        $this->post(route('app-procurement-scan-receive',$purchase['id']),['line'=>$line])->assertRedirect();
        $first=$this->service->find($purchase['id']);
        $this->assertSame('10.000000',$first['items'][0]['received']);$this->assertSame('0.000000',$first['items'][1]['received']);
        $this->post(route('app-procurement-scan-receive',$purchase['id']),['line'=>$line])->assertRedirect();
        $this->assertCount(1,$this->service->find($purchase['id'])['receipts']);
        $this->post(route('app-procurement-scan-receive',$purchase['id']))->assertRedirect();
        $complete=$this->service->find($purchase['id']);
        $this->assertSame('delivered',(new ProcurementCalculator())->deliveryStatus($complete));$this->assertCount(2,$complete['receipts']);
        $this->post(route('app-procurement-scan-receive',$purchase['id']))->assertRedirect();
        $this->assertCount(2,$this->service->find($purchase['id'])['receipts']);
        $this->get(route('app-procurement-print',['id'=>$purchase['id'],'items'=>1]))->assertOk()->assertSee('27.10.2026.')->assertDontSee('Čeka prijem');
        $this->get(route('app-procurement-show',$purchase['id']))->assertOk()->assertSee('Materijal stigao')->assertDontSee('Tok materijala')->assertDontSee('Historija prijema');
    }

    public function test_scan_failure_does_not_record_arrival_or_allow_unknown_line(): void
    {
        $purchase=$this->service->create($this->payload(false),77);$this->login();
        $this->post(route('app-procurement-scan-receive',$purchase['id']))->assertSessionHasErrors('procurement');
        $this->assertCount(0,$this->service->find($purchase['id'])['receipts']);
        $this->get(route('app-procurement-scan',['id'=>$purchase['id'],'line'=>(string)Str::uuid()]))->assertNotFound();
    }

    public function test_catalog_search_does_not_reload_requirements_or_progress(): void
    {
        $this->login();
        app(ProcurementSource::class)->shouldReceive('requirements')->never();
        $this->getJson('/app/procurement/ordering-options?catalog_only=1&q=STEEL')->assertOk()->assertJson(['requirements'=>[]]);
    }

    public function test_print_uses_saved_order_values_with_full_input_precision(): void
    {
        $this->login();$data=$this->payload(false);
        $data['document_date']='2026-10-21';$data['notes']='Stvarna napomena narudžbenice';
        $data['items'][0]=['quantity'=>'10.123456','price'=>'2.123456','vat_rate'=>'17','ordered_dimensions'=>'30x55x1500','pieces'=>'4',
            'allocations'=>[['source_id'=>'source-a','quantity'=>'10']]];
        $purchase=$this->service->create($data,77);
        $response=$this->get(route('app-procurement-print',$purchase['id']));
        $response->assertOk()->assertSee($purchase['number'])->assertSee('Dobavljač')->assertSee('21.10.2026.')
            ->assertSee('30x55x1500')->assertSee('10,123456')->assertSee('2,123456')->assertSee('Stvarna napomena narudžbenice')
            ->assertSee(\App\Services\Procurement\ProcurementFormat::number($purchase['totals']['gross']));
    }

    public function test_delete_removes_local_order_releases_requirements_and_keeps_numbers_unique(): void
    {
        $this->login();$data=$this->payload(false);$purchase=$this->service->create($data,77);
        $index=$this->get('/app/procurement');$index->assertOk()->assertSee('Obriši narudžbenicu '.$purchase['number']);
        if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/orders.html',$index->getContent());
        $this->delete(route('app-procurement-destroy',$purchase['id']))->assertRedirect(route('app-procurement'));
        $this->assertSame([],$this->service->all());$this->assertSame([],$this->service->progress());
        $this->get(route('app-procurement-show',$purchase['id']))->assertNotFound();
        $this->assertSame(77,$this->store->all()[0]['deleted_by']);
        $data['submission']=(string)Str::uuid();$next=$this->service->create($data,77);
        $this->assertNotSame($purchase['number'],$next['number']);
        $this->assertSame('10.000000',$this->service->progress()['source-a']['ordered']);
    }

    public function test_delete_requires_manage_permission_and_rejects_receipts_and_erp_attempts(): void
    {
        $purchase=$this->service->create($this->payload(false),77);
        $roles=$this->mock(\App\Support\CustomRoles::class);$roles->shouldReceive('find')->with('viewer')->andReturn(['slugs'=>['app-procurement']]);
        $this->login('viewer');$this->delete(route('app-procurement-destroy',$purchase['id']))->assertForbidden();
        $this->login();
        foreach(['erp','receipt','attempt','received_quantity'] as $state){
            $this->service->change($purchase['id'],function(&$row)use($state){$row['pantheon_key']=$state==='erp'?'ERP-1':null;$row['receipts']=$state==='receipt'?[['reference'=>'PR-1']]:[];$row['sync_attempts']=$state==='attempt'?1:0;$row['items'][0]['received']=$state==='received_quantity'?'10':'0';});
            $this->delete(route('app-procurement-destroy',$purchase['id']))->assertSessionHasErrors('procurement');
            $this->assertCount(1,$this->service->all());
        }
    }

    public function test_procurement_filter_panels_use_explicit_apply_buttons(): void
    {
        $this->login();
        $response=$this->get('/app/procurement');$response->assertOk()->assertSee('Primijeni filtere')->assertDontSee('data-auto-filter',false);
        $dom=new \DOMDocument();@$dom->loadHTML($response->getContent());$xpath=new \DOMXPath($dom);
        $this->assertSame(1,$xpath->query('//*[@id="procurement-order-filter-panel"]//input[@name="q"]')->length);
        $this->assertSame(1,$xpath->query('//*[@id="procurement-order-filters"]//button[@type="submit"]')->length);
    }

    public function test_material_page_length_validation_rejects_unsupported_sizes(): void
    {
        $this->login();
        $this->getJson('/app/procurement/materials?per_page=11')->assertUnprocessable()->assertJsonValidationErrors('per_page');
    }

    public function test_missing_label_selection_has_a_clear_message_and_selected_orders_render_item_labels(): void
    {
        $this->login();
        $this->get(route('app-procurement-labels'))->assertRedirect(route('app-procurement'))->assertSessionHas('warning');
        $purchase=$this->service->create($this->payload(),77);
        $response=$this->get(route('app-procurement-labels',['orders'=>[$purchase['id']]]));
        $response->assertOk()->assertViewHas('labels',fn($labels)=>count($labels)===2 && $labels[0]['code']==='STEEL' && $labels[1]['code']==='STEEL');
        $show=$this->get(route('app-procurement-show',$purchase['id']));if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/show.html',$show->getContent());$show->assertOk()->assertDontSee('Tok materijala')->assertDontSee('Historija prijema')
            ->assertDontSee('Dokumenti i atesti')->assertDontSee('Reklamacije')->assertDontSee('Obavijesti dobavljača i historija promjena');
    }


    public function test_legacy_inquiry_create_url_returns_to_materials_modal_without_loading_another_form(): void
    {
        $this->login();
        app(ProcurementSource::class)->shouldNotReceive('requirements');
        $this->withSession(['procurement_selected'=>['stale']])->post('/app/procurement/create',[
            'document_type'=>'inquiry','selected_json'=>json_encode(['source-a','source-b'])
        ])->assertRedirect(route('app-procurement-create-form',['document_type'=>'inquiry']))
            ->assertSessionHas('procurement_selected',['source-a','source-b']);
        $this->get('/app/procurement/create?document_type=inquiry')
            ->assertRedirect(route('app-procurement-materials',['open_inquiry'=>1]));
    }

    public function test_inquiry_modal_pdf_action_saves_selected_rns_and_opens_bilingual_pdf(): void
    {
        $this->login();
        $data=$this->inquiryPayload();$data['open_pdf']='1';
        $response=$this->post('/app/procurement',$data)->assertSessionHasNoErrors();
        $purchase=$this->service->all()[0];
        $response->assertRedirect(route('app-procurement-print',$purchase['id']));
        $this->assertCount(2,$purchase['items']);
        $this->assertSame('source-a',$purchase['items'][0]['allocations'][0]['source']['id']);
        $this->get('/app/procurement/'.$purchase['id'].'/print')->assertOk()->assertSee('Anfrage')->assertSee('Upit');
    }

    public function test_modal_options_use_explicit_selection_instead_of_stale_session(): void
    {
        $this->login();
        app(ProcurementSource::class)->shouldReceive('requirements')->once()
            ->withArgs(fn($filters,$progress)=>$filters['selected_ids']===['source-a','source-b'] && $filters['selected_only'] && $filters['_all'])
            ->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(array_values($this->sources),2,2));
        $this->withSession(['procurement_selected'=>['stale']])->postJson('/app/procurement/ordering-options',['selected'=>['source-a','source-b']])
            ->assertOk()->assertJsonPath('selected',['source-a','source-b'])->assertJsonCount(2,'requirements')->assertJsonPath('catalog',[]);
    }

    public function test_inquiry_pdf_has_no_qr_but_order_pdf_keeps_qr(): void
    {
        $this->login();
        $inquiry=$this->service->create($this->inquiryPayload(),77);
        foreach (['','?items=1'] as $query) {
            $this->get('/app/procurement/'.$inquiry['id'].'/print'.$query)->assertOk()
                ->assertSee('lang="bs"',false)->assertSee('lang="de"',false)
                ->assertDontSee('api.qrserver.com')->assertDontSee('class="qr"',false)->assertDontSee('class="item-qr"',false);
        }
        $order=$this->service->create($this->payload(),77);
        $this->get('/app/procurement/'.$order['id'].'/print')->assertOk()->assertSee('api.qrserver.com')->assertSee('class="qr"',false);
        $this->get('/app/procurement/'.$order['id'].'/print?items=1')->assertOk()->assertSee('class="item-qr"',false);
    }

    private function inquiryPayload(): array
    {
        $this->sources['source-a']['inquiry_deadline'] = '2026-10-23';
        $this->sources['source-b']['inquiry_deadline'] = '2026-10-21';
        $data = $this->payload();
        $data['document_type'] = 'inquiry';
        foreach ($data['items'] as &$line) unset($line['price']);
        return $data;
    }

    public function test_inquiry_without_prices_uses_rn_dates_and_does_not_reserve_material(): void
    {
        $purchase = $this->service->create($this->inquiryPayload(), 77);
        $this->assertSame('inquiry', $purchase['document_type']);
        $this->assertStringStartsWith('UP-', $purchase['number']);
        $this->assertSame('2026-10-21', $purchase['deadline']);
        $this->assertSame(['2026-10-23','2026-10-21'], array_column($purchase['items'], 'deadline'));
        $this->assertTrue($purchase['items'][0]['price_pending']);
        $this->assertSame([], $this->service->progress());
        $this->assertSame([], $this->service->reserved());
        $this->assertSame('inquiry', (new ProcurementCalculator())->deliveryStatus($purchase));
        $this->assertSame(0, (new ProcurementCalculator())->deadline($purchase)['days']);
    }

    public function test_inquiry_requires_prices_then_confirms_same_document_once(): void
    {
        $data = $this->inquiryPayload();
        $purchase = $this->service->create($data, 77);
        try { $this->service->confirmInquiry($purchase['id'],77); $this->fail('Missing supplier prices accepted.'); }
        catch (InvalidArgumentException $expected) { $this->assertSame('inquiry',$this->service->find($purchase['id'])['document_type']); }
        $data['items'][0]['price'] = '2.5'; $data['items'][1]['price'] = '1';
        $edited = $this->service->edit($purchase['id'],$data,77);
        $confirmed = $this->service->confirmInquiry($purchase['id'],77);
        $this->assertSame('order',$confirmed['document_type']);
        $this->assertSame($purchase['number'],$confirmed['inquiry_number']);
        $this->assertStringStartsWith('NS-',$confirmed['number']);
        $this->assertSame($edited['items'],$confirmed['items']);
        $this->assertSame($confirmed,$this->service->confirmInquiry($purchase['id'],77));
        $this->assertSame('10.000000',$this->service->progress()['source-a']['ordered']);
        $this->assertCount(1,$this->service->all());
    }

    public function test_inquiry_confirmation_rechecks_material_already_ordered_elsewhere(): void
    {
        $data = $this->inquiryPayload();
        foreach ($data['items'] as &$line) $line['price']='1';
        unset($line);
        $purchase=$this->service->create($data,77);
        $this->service->create($this->payload(),77);
        $this->expectException(InvalidArgumentException::class);
        $this->service->confirmInquiry($purchase['id'],77);
    }

    public function test_inquiry_cannot_sync_or_receive_before_confirmation(): void
    {
        $purchase=$this->service->create($this->inquiryPayload(),77);
        foreach (['sync','receive','receiveEvent','receiveScan'] as $action) {
            try {
                match($action) {
                    'sync'=>$this->service->sync($purchase['id'],77),
                    'receive'=>$this->service->receive($purchase['id'],['1','0'],'PR-1',77),
                    'receiveEvent'=>$this->service->receiveEvent($purchase['id'],[],77),
                    'receiveScan'=>$this->service->receiveScan($purchase['id'],null,77),
                };
                $this->fail('Unconfirmed inquiry accepted: '.$action);
            } catch (InvalidArgumentException $expected) { $this->assertSame($purchase,$this->service->find($purchase['id'])); }
        }
    }

    public function test_inquiry_http_flow_prints_bosnian_and_german_then_accepts_supplier_prices(): void
    {
        $this->login();
        $data=$this->inquiryPayload();
        $this->post('/app/procurement',$data)->assertRedirect();
        $purchase=$this->service->all()[0];
        $preview=$this->get('/app/procurement/'.$purchase['id'].'/print');
        if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/inquiry.html',$preview->getContent());
        $preview->assertOk()->assertSee('Upit za sirovine')->assertSee('Anfrage für Rohmaterial')->assertSee('Liefertermin')->assertSee('Rok isporuke')->assertSee('23.10.2026.')->assertSee('21.10.2026.')->assertSee('lang="bs"',false)->assertSee('lang="de"',false);
        $preview=$this->get('/app/procurement/'.$purchase['id']);
        if(getenv('PROCUREMENT_PREVIEW_DIR')) file_put_contents(getenv('PROCUREMENT_PREVIEW_DIR').'/inquiry-show.html',$preview->getContent());
        $preview->assertOk()->assertSee('Potvrdi upit kao narudžbu')->assertDontSee('Pokušaj Pantheon prijenos');
        $this->get('/app/procurement')->assertOk()->assertSee('Upit');
        $this->get('/app/procurement/'.$purchase['id'].'/edit')->assertOk()->assertSee('Izmjena upita');
        $this->post('/app/procurement/'.$purchase['id'].'/confirm-inquiry')->assertSessionHasErrors('procurement');
        $data['items'][0]['price']='2.5';$data['items'][1]['price']='1';
        $this->post('/app/procurement/'.$purchase['id'].'/edit',$data)->assertRedirect('/app/procurement/'.$purchase['id'])->assertSessionHasNoErrors();
        $this->post('/app/procurement/'.$purchase['id'].'/confirm-inquiry')->assertRedirect('/app/procurement/'.$purchase['id'])->assertSessionHasNoErrors();
        $this->assertSame('order',$this->service->find($purchase['id'])['document_type']);
        $this->get('/app/procurement/'.$purchase['id'].'/print')->assertOk()->assertSee('Nabavka sirovina')->assertDontSee('Anfrage für Rohmaterial');
    }

    public function test_ordering_options_expose_saved_checkbox_selection(): void
    {
        $this->login();
        app(ProcurementSource::class)->shouldReceive('requirements')->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([]),0,10));
        $this->withSession(['procurement_selected'=>['source-a','source-b']])->getJson('/app/procurement/ordering-options')->assertOk()->assertJsonPath('selected',['source-a','source-b']);
    }

    public function test_filtered_select_all_includes_other_pages_without_querying_the_erp_again(): void
    {
        $this->login();
        $matches=[];for($i=0;$i<1988;$i++)$matches[]='filtered-'.$i;
        app(ProcurementSource::class)->shouldNotReceive('requirements');
        $token=(string) Str::uuid();
        $this->withSession(['procurement_selected'=>['outside'],'procurement_filter_snapshots'=>[$token=>$matches]])
            ->postJson('/app/procurement/selection',['filtered'=>'add','filter_token'=>$token])
            ->assertOk()->assertJsonPath('count',1989)->assertSessionHas('procurement_selected',fn($ids)=>in_array('filtered-1987',$ids,true) && in_array('outside',$ids,true));
        $this->postJson('/app/procurement/selection',['filtered'=>'remove','filter_token'=>$token])->assertOk()->assertJsonPath('selected',['outside']);
    }

    public function test_expired_filter_snapshot_does_not_change_the_selection_or_query_erp(): void
    {
        $this->login();app(ProcurementSource::class)->shouldNotReceive('requirements');
        $this->withSession(['procurement_selected'=>['source-a']])->postJson('/app/procurement/selection',['filtered'=>'add','filter_token'=>(string) Str::uuid()])
            ->assertUnprocessable()->assertSessionHas('procurement_selected',['source-a']);
    }

    public function test_zero_erp_quantity_stays_in_ordering_options_and_allows_manual_specification(): void
    {
        $this->login();$this->sources['source-a']['required']='0';
        $row=$this->sources['source-a']+['remaining'=>'0'];
        app(ProcurementSource::class)->shouldReceive('requirements')->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$row]),1,10));
        $this->withSession(['procurement_selected'=>['source-a']])->getJson('/app/procurement/ordering-options')->assertOk()->assertJsonPath('requirements.0.id','source-a');
        $data=$this->payload(false);
        $data['items']=[['quantity'=>'12','price'=>'2.5','vat_rate'=>'17','ordered_dimensions'=>'20x30x800','pieces'=>'1',
            'allocations'=>[['source_id'=>'source-a','quantity'=>'0']]]];
        $this->postJson('/app/procurement',$data)->assertRedirect()->assertSessionHasNoErrors();
        $saved=$this->service->all()[0];
        $this->assertSame('12.000000',$saved['items'][0]['quantity']);
        $this->assertSame('source-a',$saved['items'][0]['allocations'][0]['source']['id']);
        $this->assertSame('0.000000',$saved['items'][0]['allocations'][0]['quantity']);
        $this->assertSame('0',$saved['items'][0]['source']['required']);
    }

    public function test_bulk_order_preserves_more_than_one_hundred_rn_allocations(): void
    {
        $this->login();$allocations=[];
        for($i=0;$i<125;$i++){
            $id='bulk-'.$i;$this->sources[$id]=array_replace($this->sources['source-a'],['id'=>$id,'work_order_key'=>'key-'.$i,'required'=>'1']);
            $allocations[]=['source_id'=>$id,'quantity'=>'1'];
        }
        $data=$this->payload(false);$data['items']=[['quantity'=>'125','price'=>'1','vat_rate'=>'17','ordered_dimensions'=>'20x30x5000','allocations'=>$allocations]];
        $this->postJson('/app/procurement',$data)->assertRedirect()->assertSessionHasNoErrors();
        $saved=$this->service->all()[0];$this->assertCount(125,$saved['items'][0]['allocations']);
        $this->assertSame('125.000000',$saved['items'][0]['quantity']);
    }

    public function test_empty_ordering_modal_does_not_load_all_work_orders_catalog_or_stock(): void
    {
        $this->login();app(ProcurementSource::class)->shouldNotReceive('requirements');
        $this->getJson('/app/procurement/ordering-options')->assertOk()->assertExactJson(['requirements'=>[],'catalog'=>[],'stock'=>[],'selected'=>[],'nextPage'=>null]);
    }

    public function test_initial_ordering_options_only_load_explicitly_selected_rns(): void
    {
        $this->login();
        app(ProcurementSource::class)->shouldReceive('requirements')->once()->withArgs(fn($filters,$progress)=>$filters['selected_only']===true && $filters['selected_ids']===['source-b'] && $filters['_all']===true)
            ->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$this->sources['source-b']+['remaining'=>'3']]),1,1));
        $this->withSession(['procurement_selected'=>['source-b']])->postJson('/app/procurement/ordering-options',['source_ids'=>[]])
            ->assertOk()->assertJsonPath('requirements.0.id','source-b')->assertJsonPath('catalog',[]);
    }

    public function test_rn_picker_limits_queries_to_material_search_and_requested_page(): void
    {
        $this->login();
        app(ProcurementSource::class)->shouldReceive('requirements')->once()->withArgs(fn($filters,$progress)=>$filters===['material'=>'STEEL','q'=>'RN-1','page'=>'2','per_page'=>50])
            ->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$this->sources['source-a']+['remaining'=>'10']]),101,50,2));
        $this->getJson('/app/procurement/ordering-options?material=STEEL&q=RN-1&page=2')->assertOk()->assertJsonPath('nextPage',3)->assertJsonPath('catalog',[])->assertJsonPath('stock',[]);
    }

    public function test_select_all_resolves_only_ids_once_and_reuses_them(): void
    {
        $this->login();$token=(string) Str::uuid();$filters=['q'=>'STEEL','unit'=>'KG','page'=>3,'per_page'=>10];
        app(ProcurementSource::class)->shouldReceive('requirementIds')->once()->with($filters,[])->andReturn(['source-a','source-b']);
        app(ProcurementSource::class)->shouldNotReceive('requirements');
        $this->withSession(['procurement_filter_snapshots'=>[$token=>['filters'=>$filters,'ids'=>null]]])
            ->postJson('/app/procurement/selection',['filtered'=>'add','filter_token'=>$token])->assertOk()->assertJsonPath('filtered_ids',['source-a','source-b']);
        $this->postJson('/app/procurement/selection',['filtered'=>'remove','filter_token'=>$token])->assertOk()->assertJsonPath('count',0);
    }

    public function test_material_page_does_not_fetch_full_filtered_identity_list(): void
    {
        $this->login();
        $row=$this->sources['source-a']+['required_date'=>null,'ordered'=>'0','received'=>'0','remaining'=>'10','missing'=>'10','purchases'=>[],'suppliers'=>[],'late'=>false,'state'=>'not_ordered'];
        app(ProcurementSource::class)->shouldReceive('requirements')->once()->withArgs(fn($filters,$progress)=>$filters['page']==='3' && $filters['per_page']==='10' && empty($filters['_all']))
            ->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$row]),1988,10,3));
        app(ProcurementSource::class)->shouldNotReceive('requirementIds');
        $this->get('/app/procurement/materials?page=3&per_page=10')->assertOk()->assertViewHas('filteredTotal',1988)->assertViewHas('filteredIds',['source-a']);
    }

    public function test_restoring_catalog_line_only_loads_its_exact_catalog_source(): void
    {
        $this->login();$id='catalog_'.base64_encode('STEEL');$this->sources[$id]=array_replace($this->sources['source-a'],['id'=>$id,'stock_order'=>true]);
        app(ProcurementSource::class)->shouldNotReceive('requirements');
        $this->postJson('/app/procurement/ordering-options',['source_ids'=>[$id]])->assertOk()->assertJsonPath('requirements',[])->assertJsonPath('catalog.0.id',$id);
    }

    public function test_off_page_selection_uses_a_count_without_fetching_matching_identities(): void
    {
        $this->login();
        $row=$this->sources['source-a']+['required_date'=>null,'ordered'=>'0','received'=>'0','remaining'=>'10','missing'=>'10','purchases'=>[],'suppliers'=>[],'late'=>false,'state'=>'not_ordered'];
        app(ProcurementSource::class)->shouldReceive('requirements')->once()->andReturn(new \Illuminate\Pagination\LengthAwarePaginator(collect([$row]),1988,10));
        app(ProcurementSource::class)->shouldReceive('requirementCount')->once()->withArgs(fn($filters,$progress)=>$filters['selected_only']===true && $filters['selected_ids']===['source-a','outside'])->andReturn(1);
        app(ProcurementSource::class)->shouldNotReceive('requirementIds');
        $this->withSession(['procurement_selected'=>['source-a','outside']])->get('/app/procurement/materials')->assertOk()->assertViewHas('filteredSelected',1);
    }
}
