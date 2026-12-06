<?php

namespace Tests\Feature\Production;

use App\Models\BillOfMaterial;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\RawMaterial;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\BillOfMaterialService;
use App\Services\ProductionRunService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionCostingTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private User $accountant;

    private Warehouse $warehouse;

    private ProductType $productType;

    private RawMaterial $materialA;

    private RawMaterial $materialB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->manager = User::factory()->productionManagement()->create();
        $this->accountant = User::factory()->accountant()->create();
        $this->warehouse = Warehouse::factory()->create([
            'type' => 'production',
            'has_production_module' => true,
        ]);
        $this->productType = ProductType::factory()->create([
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
        $this->materialA = RawMaterial::factory()->create([
            'name' => 'Material A',
            'quantity' => 100,
            'unit_cost' => 10,
        ]);
        $this->materialB = RawMaterial::factory()->create([
            'name' => 'Material B',
            'quantity' => 100,
            'unit_cost' => 20,
        ]);
    }

    public function test_a_bom_production_run_calculates_standard_and_actual_cost(): void
    {
        $bom = $this->bom();

        $run = ProductionRunService::create([
            'bill_of_material_id' => $bom->id,
            'production_date' => now()->toDateString(),
            'output_warehouse_id' => $this->warehouse->id,
            'finished_quantity' => 10,
            'created_by' => $this->manager->id,
        ], $this->manager);

        $this->assertSame(380.0, (float) $run->standard_cost);
        $this->assertSame(300.0, (float) $run->actual_material_cost);
        $this->assertSame(50.0, (float) $run->labor_cost);
        $this->assertSame(30.0, (float) $run->overhead_cost);
        $this->assertSame(380.0, (float) $run->total_cost);
        $this->assertSame(0.0, (float) $run->variance);
        $this->assertStringStartsWith('WO-', $run->work_order_number);

        $this->assertSame(80.0, (float) $this->materialA->fresh()->quantity);
        $this->assertSame(95.0, (float) $this->materialB->fresh()->quantity);
        $this->assertNotNull($run->wip_journal_entry_id);
    }

    public function test_reviewing_a_run_posts_finished_goods_at_the_calculated_cost(): void
    {
        $bom = $this->bom();

        $run = ProductionRunService::create([
            'bill_of_material_id' => $bom->id,
            'production_date' => now()->toDateString(),
            'output_warehouse_id' => $this->warehouse->id,
            'finished_quantity' => 10,
            'created_by' => $this->manager->id,
        ], $this->manager);

        ProductionRunService::review($run, ['status' => 'reviewed'], $this->accountant->id);

        $run->refresh();
        $inventory = Inventory::query()->firstOrFail();
        $batch = StockBatch::query()->where('batch_number', 'PR-'.$run->id)->firstOrFail();

        $this->assertSame('reviewed', $run->status);
        $this->assertNotNull($run->completed_at);
        $this->assertNotNull($run->completion_journal_entry_id);
        $this->assertSame(10, $inventory->quantity);
        $this->assertSame(38.0, (float) $batch->unit_cost);
        $this->assertSame(380.0, (float) $run->total_cost);
    }

    public function test_a_bom_with_wastage_increases_the_standard_material_cost(): void
    {
        $bom = BillOfMaterialService::create([
            'name' => 'Wastage BOM',
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'output_quantity' => 10,
            'output_unit' => 'units',
            'labor_cost' => 0,
            'overhead_cost' => 0,
            'items' => [[
                'raw_material_id' => $this->materialA->id,
                'quantity' => 10,
                'wastage_percent' => 10,
                'unit_cost' => 10,
            ]],
        ], $this->manager);

        $this->assertSame(110.0, $bom->fresh('items')->standardMaterialCost());
        $this->assertSame(110.0, $bom->fresh('items')->standardTotalCost());
    }

    private function bom(): BillOfMaterial
    {
        return BillOfMaterialService::create([
            'name' => 'Test BOM',
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'output_quantity' => 10,
            'output_unit' => 'units',
            'labor_cost' => 50,
            'overhead_cost' => 30,
            'items' => [
                [
                    'raw_material_id' => $this->materialA->id,
                    'quantity' => 20,
                    'wastage_percent' => 0,
                    'unit_cost' => 10,
                ],
                [
                    'raw_material_id' => $this->materialB->id,
                    'quantity' => 5,
                    'wastage_percent' => 0,
                    'unit_cost' => 20,
                ],
            ],
        ], $this->manager);
    }
}
