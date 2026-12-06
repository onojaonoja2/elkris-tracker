<?php

namespace Tests\Feature\Sales;

use App\Filament\Pages\SalesOperationsDashboard;
use App\Filament\Pages\WarehouseManagerDashboard;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesRecordService;
use App\Support\WarehouseOptions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MiniWarehouseTest extends TestCase
{
    use RefreshDatabase;

    private State $lagos;

    private User $asm;

    private Warehouse $miniWarehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $region = Region::create(['name' => 'Test Region', 'code' => 'TR']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $south->id,
        ]);

        $this->asm = User::factory()->areaSalesManager()->create();
        $this->asm->assignedStates()->attach($this->lagos);

        $this->miniWarehouse = Warehouse::factory()->create([
            'name' => 'Lagos Mini Warehouse',
            'type' => 'mini',
            'state_id' => $this->lagos->id,
            'manager_id' => $this->asm->id,
            'is_active' => true,
        ]);

        $this->productType = ProductType::factory()->create(['name' => 'Mini Product']);

        Inventory::create([
            'warehouse_id' => $this->miniWarehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 5,
        ]);
    }

    public function test_csr_in_the_state_is_routed_to_the_mini_warehouse(): void
    {
        $csr = User::factory()->communitySalesRepresentative()->create(['state_id' => $this->lagos->id]);

        $this->assertSame($this->miniWarehouse->id, Warehouse::miniForAgent($csr)?->id);
        $this->assertSame([$this->miniWarehouse->id => $this->miniWarehouse->name], WarehouseOptions::forAgent($csr));
    }

    public function test_asm_gets_the_operations_dashboard_but_not_the_warehouse_manager_dashboard(): void
    {
        $this->actingAs($this->asm);

        $this->get(SalesOperationsDashboard::getUrl())->assertOk();
        $this->assertFalse(WarehouseManagerDashboard::canViewNavigation());
    }

    public function test_asm_can_record_a_direct_sale_from_the_mini_warehouse(): void
    {
        $sale = SalesRecordService::submitWarehouseDirectSale([
            'warehouse_id' => $this->miniWarehouse->id,
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 2,
                'price' => 500,
            ]],
        ], $this->asm->id);

        $this->assertSame('area_sales_manager', $sale->agent_type);
        $this->assertSame($this->miniWarehouse->id, $sale->warehouse_id);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $this->miniWarehouse->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);
    }
}
