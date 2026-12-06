<?php

namespace Tests\Feature\Inventory;

use App\Filament\Pages\InventoryValuation;
use App\Filament\Pages\ProductionCosting;
use App\Filament\Resources\BillOfMaterials\Pages\CreateBillOfMaterial;
use App\Filament\Resources\StockAdjustments\Pages\CreateStockAdjustment;
use App\Models\ProductType;
use App\Models\RawMaterial;
use App\Models\StockBatch;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PhaseDPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_and_production_pages_are_accessible(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        foreach ([
            '/admin/bill-of-materials',
            '/admin/bill-of-materials/create',
            '/admin/stock-adjustments',
            '/admin/stock-adjustments/create',
            '/admin/inventory-valuation',
            '/admin/production-costing',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_fefo_picking_can_be_previewed_from_the_valuation_page(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create();

        StockBatch::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'batch_number' => 'FEFO-1',
            'quantity_received' => 5,
            'quantity_remaining' => 5,
            'unit_cost' => 10,
            'status' => 'available',
        ]);

        Livewire::test(InventoryValuation::class)
            ->set('warehouseId', $warehouse->id)
            ->set('productTypeId', $productType->id)
            ->set('grammage', 100)
            ->set('pickQuantity', 2)
            ->call('runFefoPick')
            ->assertSet('pickResults.0.batch_number', 'FEFO-1')
            ->assertSet('pickResults.0.quantity', 2);
    }

    public function test_a_bill_of_materials_can_be_created_through_the_form(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        $productType = ProductType::factory()->create(['name' => 'BOM Form Product']);
        $rawMaterial = RawMaterial::factory()->create(['unit_cost' => 25]);

        Livewire::test(CreateBillOfMaterial::class)
            ->fillForm([
                'name' => 'Form BOM',
                'product_type_id' => $productType->id,
                'grammage' => 100,
                'output_quantity' => 10,
                'output_unit' => 'units',
                'labor_cost' => 0,
                'overhead_cost' => 0,
                'is_active' => true,
                'items' => [[
                    'raw_material_id' => $rawMaterial->id,
                    'quantity' => 2,
                    'wastage_percent' => 0,
                    'unit_cost' => 25,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('bill_of_materials', ['name' => 'Form BOM']);
    }

    public function test_a_stock_adjustment_can_be_requested_through_the_form(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Adjustment Form Product']);

        Livewire::test(CreateStockAdjustment::class)
            ->fillForm([
                'warehouse_id' => $warehouse->id,
                'adjustment_date' => now()->toDateString(),
                'type' => 'increase',
                'reason' => 'Found in stock count',
                'items' => [[
                    'product_type_id' => $productType->id,
                    'grammage' => 100,
                    'quantity' => 2,
                    'unit_cost' => 50,
                ]],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('stock_adjustments', [
            'warehouse_id' => $warehouse->id,
            'reason' => 'Found in stock count',
            'status' => 'pending',
        ]);
    }

    public function test_production_costing_page_switches_to_bom_standards(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ProductionCosting::class)
            ->assertOk()
            ->call('setTab', 'boms')
            ->assertSet('tab', 'boms');
    }
}
