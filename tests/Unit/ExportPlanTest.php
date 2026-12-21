<?php

namespace Tests\Unit;

use App\Services\Production\ExportPlanService;
use App\Services\Production\PantheonExportSource;
use App\Services\Production\ProductionExecutionStore;
use App\Services\Production\ProtectionExecutionService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class ExportPlanTest extends TestCase
{
    private string $directory;
    protected function tearDown(): void { if (isset($this->directory)) File::deleteDirectory($this->directory); parent::tearDown(); }
    public function test_grouping_preserves_individual_positions_and_filters_before_pagination(): void
    {
        $this->directory = sys_get_temp_dir().'/enalog-export-overview-'.Str::uuid(); $store = new ProductionExecutionStore($this->directory);
        $source = Mockery::mock(PantheonExportSource::class); $positions = [];
        foreach (range(1, 55) as $n) $positions[] = ['id' => $n, 'reference' => '2601100999031/'.$n, 'order_key' => '2601100999031', 'order_number' => '26-0110-999031',
            'position' => $n, 'required_quantity' => '100', 'dispatched_quantity' => '0', 'native_package_quantity' => '2', 'code' => 'PROD', 'unit' => 'KO',
            'customer' => $n <= 30 ? 'Kupac B' : 'Kupac A', 'customer_document' => 'PO', 'deadline' => null, 'planned_delivery_date' => null];
        $ordered = array_merge(array_slice($positions, 30), array_slice($positions, 0, 30));
        $firstPage = array_slice($ordered, 0, 50);
        $lastPage = array_slice($ordered, 50);
        $source->shouldReceive('page')->once()->with(['group' => 'customer'], 50)
            ->andReturn(['positions' => $firstPage, 'total' => 55, 'page' => 1]);
        $source->shouldReceive('page')->once()->with(['group' => 'customer', 'page' => 2], 50)
            ->andReturn(['positions' => $lastPage, 'total' => 55, 'page' => 2]);
        $source->shouldReceive('positions')->times(3)->andReturn($positions);
        $source->shouldReceive('bindings')->once()->with($firstPage)->andReturn([]);
        $source->shouldReceive('bindings')->once()->with($lastPage)->andReturn([]);
        $source->shouldReceive('bindings')->times(3)->with($positions)->andReturn([]);
        $source->shouldReceive('units')->andReturn([]);
        $protection = Mockery::mock(ProtectionExecutionService::class); $protection->shouldReceive('packingReadiness')->with([], Mockery::type('array'))->andReturn([]);
        $plan = new ExportPlanService($source, $store, $protection);
        $first = $plan->overview(['group' => 'customer']); $this->assertSame(55, $first['total']); $this->assertCount(50, $first['rows']);
        $this->assertSame('Kupac A', $first['rows'][0]['customer']); $this->assertSame(31, $first['rows'][0]['position']);
        $last = $plan->overview(['group' => 'customer', 'page' => 2]); $this->assertCount(5, $last['rows']);
        $this->assertSame(0, $plan->overview(['status' => 'closed'])['total']); $this->assertSame(55, $plan->overview(['status' => 'waiting'])['total']);
        $this->assertSame(0, $plan->overview(['late_only' => true])['total']);
        $this->assertCount(55, array_unique(array_column(array_merge($first['rows'], $last['rows']), 'reference')));
    }
}
