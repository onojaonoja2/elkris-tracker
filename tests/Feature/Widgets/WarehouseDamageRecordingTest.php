<?php

namespace Tests\Feature\Widgets;

use App\Enums\DamageSource;
use App\Filament\Pages\WarehouseDamagedStock;
use App\Filament\Widgets\WarehouseDamagedReturnsWidget;
use App\Models\DamagedStockReturn;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WarehouseDamageRecordingTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_manager_records_damage_from_the_damaged_stock_page(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $warehouse = Warehouse::factory()->create(['manager_id' => $manager->id]);
        $productType = ProductType::factory()->create(['name' => 'Ora herbal mix']);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 8,
        ]);

        $this->actingAs($manager);

        Livewire::test(WarehouseDamagedStock::class)
            ->mountAction('recordDamage')
            ->fillForm([
                'warehouse_id' => $warehouse->id,
            ])
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $productType->id,
                'grammage' => '100',
                'quantity' => 2,
                'reason' => 'Damaged on receipt',
            ]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 6,
        ]);
        $this->assertDatabaseHas('damaged_stock_returns', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'quantity' => 2,
            'source' => DamageSource::WarehouseDamage->value,
            'status' => 'approved',
        ]);
        $this->assertSame(DamageSource::WarehouseDamage->value, DamagedStockReturn::first()->source);
    }

    public function test_agent_return_widget_excludes_warehouse_recorded_damage(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $warehouse = Warehouse::factory()->create(['manager_id' => $manager->id]);
        $productType = ProductType::factory()->create();

        $agentReturn = DamagedStockReturn::factory()->approved()->create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'source' => DamageSource::AgentReturn->value,
        ]);

        $warehouseDamage = DamagedStockReturn::factory()->approved()->create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'source' => DamageSource::WarehouseDamage->value,
        ]);

        $this->actingAs($manager);

        Livewire::test(WarehouseDamagedReturnsWidget::class)
            ->assertCanSeeTableRecords([$agentReturn])
            ->assertCanNotSeeTableRecords([$warehouseDamage]);
    }

    public function test_damage_page_is_only_accessible_to_warehouse_managers(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $this->actingAs($manager);
        $this->assertTrue(WarehouseDamagedStock::canAccess());

        $sales = User::factory()->sales()->create();
        $this->actingAs($sales);
        $this->assertFalse(WarehouseDamagedStock::canAccess());
    }
}
