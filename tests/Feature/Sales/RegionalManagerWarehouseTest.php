<?php

namespace Tests\Feature\Sales;

use App\Filament\Pages\SalesOperationsDashboard;
use App\Filament\Pages\WarehouseManagerDashboard;
use App\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use App\Filament\Widgets\WarehouseStocksWidget;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RegionalManagerWarehouseTest extends TestCase
{
    use RefreshDatabase;

    private SalesRegion $south;

    private State $lagos;

    private User $regionalManager;

    private Warehouse $assignedWarehouse;

    private Warehouse $unassignedWarehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->south = SalesRegion::query()->where('code', 'SOUTH')->firstOrFail();
        $north = SalesRegion::query()->where('code', 'NORTH')->firstOrFail();
        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $northRegion = Region::create(['name' => 'North Central', 'code' => 'NC']);

        $this->lagos = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
            'sales_region_id' => $this->south->id,
        ]);
        $kogi = State::create([
            'name' => 'Kogi',
            'code' => 'NG-KO',
            'region_id' => $northRegion->id,
            'sales_region_id' => $north->id,
        ]);

        $this->regionalManager = User::factory()->regionalManager()->create([
            'sales_region_id' => $this->south->id,
        ]);
        $warehouseManager = User::factory()->warehouseManager()->create();

        $this->assignedWarehouse = Warehouse::factory()->create([
            'name' => 'Lagos Assigned Warehouse',
            'state_id' => $this->lagos->id,
            'manager_id' => $warehouseManager->id,
            'regional_manager_id' => $this->regionalManager->id,
        ]);
        $this->unassignedWarehouse = Warehouse::factory()->create([
            'name' => 'Kogi Unassigned Warehouse',
            'state_id' => $kogi->id,
            'regional_manager_id' => null,
        ]);

        $this->productType = ProductType::factory()->create([
            'name' => 'Regional Product',
            'available_grammages' => [100],
        ]);

        foreach ([$this->assignedWarehouse, $this->unassignedWarehouse] as $warehouse) {
            Inventory::create([
                'warehouse_id' => $warehouse->id,
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'quantity' => 20,
            ]);
        }
    }

    public function test_regional_manager_gets_scoped_warehouse_operations(): void
    {
        $this->actingAs($this->regionalManager);

        $this->assertTrue($this->regionalManager->canAccessWarehouseManagerDashboard());
        $this->assertTrue(WarehouseManagerDashboard::canViewNavigation());

        Livewire::test(WarehouseManagerDashboard::class)->assertOk();

        Livewire::test(WarehouseStocksWidget::class)
            ->assertCanSeeTableRecords([
                Inventory::where('warehouse_id', $this->assignedWarehouse->id)->first(),
            ])
            ->assertCanNotSeeTableRecords([
                Inventory::where('warehouse_id', $this->unassignedWarehouse->id)->first(),
            ]);
    }

    public function test_regional_manager_can_record_a_sale_from_an_assigned_warehouse(): void
    {
        $sale = SalesRecordService::submitWarehouseDirectSale([
            'warehouse_id' => $this->assignedWarehouse->id,
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 5,
                'price' => 500,
            ]],
        ], $this->regionalManager->id);

        $this->assertSame('regional_manager', $sale->agent_type);
        $this->assertSame($this->lagos->id, $sale->state_id);
        $this->assertSame($this->south->id, $sale->sales_region_id);
        $this->assertSame(15, Inventory::where('warehouse_id', $this->assignedWarehouse->id)->value('quantity'));
    }

    public function test_regional_manager_can_dispatch_stock_from_an_assigned_warehouse(): void
    {
        $this->actingAs($this->regionalManager);

        Livewire::test(WarehouseManagerDashboard::class)
            ->mountAction('dispatchStock')
            ->set('mountedActions.0.data.from_warehouse_id', $this->assignedWarehouse->id)
            ->set('mountedActions.0.data.to_type', 'warehouse')
            ->set('mountedActions.0.data.to_warehouse_id', $this->unassignedWarehouse->id)
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $this->productType->id,
                'grammage' => '100',
                'quantity' => 4,
            ]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('stock_transfers', [
            'from_warehouse_id' => $this->assignedWarehouse->id,
            'to_warehouse_id' => $this->unassignedWarehouse->id,
            'status' => 'dispatched',
        ]);
        $this->assertSame(16, Inventory::where('warehouse_id', $this->assignedWarehouse->id)->value('quantity'));
    }

    public function test_regional_manager_cannot_record_a_sale_from_an_unassigned_warehouse(): void
    {
        $this->expectException(ValidationException::class);

        SalesRecordService::submitWarehouseDirectSale([
            'warehouse_id' => $this->unassignedWarehouse->id,
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 5,
                'price' => 500,
            ]],
        ], $this->regionalManager->id);
    }

    public function test_mini_warehouse_can_have_an_asm_manager_and_an_rm_in_charge(): void
    {
        $asm = User::factory()->areaSalesManager()->create([
            'regional_manager_id' => $this->regionalManager->id,
            'sales_region_id' => $this->south->id,
        ]);
        $asm->assignedStates()->attach($this->lagos);

        $mini = Warehouse::factory()->create([
            'name' => 'Lagos Mini',
            'type' => 'mini',
            'state_id' => $this->lagos->id,
            'manager_id' => $asm->id,
            'regional_manager_id' => $this->regionalManager->id,
        ]);

        $this->assertTrue($this->regionalManager->warehouseIdsInCharge()->contains($mini->id));
        $this->assertTrue($asm->warehouseIdsInCharge()->contains($mini->id));

        $this->actingAs($this->regionalManager);
        Livewire::test(WarehouseManagerDashboard::class)->assertOk();

        $this->actingAs($asm);
        $this->get(SalesOperationsDashboard::getUrl())->assertOk();
        $this->assertFalse(WarehouseManagerDashboard::canViewNavigation());
    }

    public function test_admin_can_assign_a_regional_manager_to_any_warehouse_in_the_same_region(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateWarehouse::class)
            ->fillForm([
                'name' => 'New Regional Warehouse',
                'type' => 'state',
                'state_id' => $this->lagos->id,
                'regional_manager_id' => $this->regionalManager->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('warehouses', [
            'name' => 'New Regional Warehouse',
            'regional_manager_id' => $this->regionalManager->id,
        ]);
    }

    public function test_admin_cannot_assign_a_regional_manager_outside_the_warehouse_region(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateWarehouse::class)
            ->fillForm([
                'name' => 'Wrong Region Warehouse',
                'type' => 'mini',
                'state_id' => $this->unassignedWarehouse->state_id,
                'manager_id' => $this->regionalManager->id,
                'regional_manager_id' => $this->regionalManager->id,
            ])
            ->call('create')
            ->assertHasFormErrors(['regional_manager_id']);
    }

    public function test_regional_manager_stock_transfer_list_is_scoped_to_assigned_warehouses(): void
    {
        $otherWarehouse = Warehouse::factory()->create([
            'name' => 'Other Region Warehouse',
            'state_id' => $this->unassignedWarehouse->state_id,
        ]);

        $assignedTransfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $this->assignedWarehouse->id,
            'status' => 'approved',
        ]);
        $otherTransfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $otherWarehouse->id,
            'status' => 'approved',
        ]);

        $this->actingAs($this->regionalManager);

        Livewire::test(ListStockTransfers::class)
            ->assertCanSeeTableRecords([$assignedTransfer])
            ->assertCanNotSeeTableRecords([$otherTransfer]);
    }
}
