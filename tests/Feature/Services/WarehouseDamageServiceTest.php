<?php

namespace Tests\Feature\Services;

use App\Enums\DamageSource;
use App\Models\DamagedInventory;
use App\Models\DamagedStockReturn;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\WarehouseDamageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WarehouseDamageServiceTest extends TestCase
{
    use RefreshDatabase;

    private function warehouseManager(): User
    {
        return User::factory()->warehouseManager()->create();
    }

    private function managedWarehouse(User $manager): Warehouse
    {
        return Warehouse::factory()->create(['manager_id' => $manager->id]);
    }

    private function productType(string $name = 'Ora herbal mix'): ProductType
    {
        return ProductType::factory()->create(['name' => $name]);
    }

    private function inventory(Warehouse $warehouse, ProductType $productType, int $grammage, int $quantity): Inventory
    {
        return Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => $grammage,
            'quantity' => $quantity,
        ]);
    }

    public function test_manager_records_a_multi_item_damage_report(): void
    {
        $manager = $this->warehouseManager();
        $warehouse = $this->managedWarehouse($manager);
        $firstProduct = $this->productType('Ora herbal mix');
        $secondProduct = $this->productType('African bitters');

        $this->inventory($warehouse, $firstProduct, 100, 10);
        $this->inventory($warehouse, $secondProduct, 200, 20);

        $batchId = WarehouseDamageService::record([
            'warehouse_id' => $warehouse->id,
            'items' => [
                [
                    'product_type_id' => $firstProduct->id,
                    'grammage' => 100,
                    'quantity' => 3,
                    'reason' => 'Crushed in transit',
                ],
                [
                    'product_type_id' => $secondProduct->id,
                    'grammage' => 200,
                    'quantity' => 5,
                    'reason' => 'Water damage',
                ],
            ],
        ], $manager->id);

        $this->assertNotSame('', $batchId);

        $returns = DamagedStockReturn::where('damage_batch_id', $batchId)->get();

        $this->assertCount(2, $returns);
        $this->assertTrue($returns->every(fn (DamagedStockReturn $return): bool => $return->source === DamageSource::WarehouseDamage->value));
        $this->assertTrue($returns->every(fn (DamagedStockReturn $return): bool => $return->status === 'approved'));
        $this->assertTrue($returns->every(fn (DamagedStockReturn $return): bool => $return->user_id === $manager->id));

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $firstProduct->id,
            'grammage' => 100,
            'quantity' => 7,
        ]);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $secondProduct->id,
            'grammage' => 200,
            'quantity' => 15,
        ]);

        $this->assertSame(2, DamagedInventory::whereIn('damaged_stock_return_id', $returns->modelKeys())->count());
        $this->assertDatabaseHas('damaged_inventory', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $firstProduct->id,
            'grammage' => 100,
            'quantity' => 3,
            'status' => 'in_stock',
        ]);
    }

    public function test_duplicate_product_lines_are_aggregated_before_stock_check(): void
    {
        $manager = $this->warehouseManager();
        $warehouse = $this->managedWarehouse($manager);
        $productType = $this->productType();

        $this->inventory($warehouse, $productType, 100, 10);

        try {
            WarehouseDamageService::record([
                'warehouse_id' => $warehouse->id,
                'items' => [
                    ['product_type_id' => $productType->id, 'grammage' => 100, 'quantity' => 6],
                    ['product_type_id' => $productType->id, 'grammage' => 100, 'quantity' => 6],
                ],
            ], $manager->id);

            $this->fail('Expected the damage report to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
        $this->assertSame(0, DamagedStockReturn::count());
    }

    public function test_insufficient_stock_rejects_the_whole_report(): void
    {
        $manager = $this->warehouseManager();
        $warehouse = $this->managedWarehouse($manager);
        $firstProduct = $this->productType('Ora herbal mix');
        $secondProduct = $this->productType('African bitters');

        $this->inventory($warehouse, $firstProduct, 100, 10);
        $this->inventory($warehouse, $secondProduct, 200, 1);

        try {
            WarehouseDamageService::record([
                'warehouse_id' => $warehouse->id,
                'items' => [
                    ['product_type_id' => $firstProduct->id, 'grammage' => 100, 'quantity' => 2],
                    ['product_type_id' => $secondProduct->id, 'grammage' => 200, 'quantity' => 2],
                ],
            ], $manager->id);

            $this->fail('Expected the damage report to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $firstProduct->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $secondProduct->id,
            'grammage' => 200,
            'quantity' => 1,
        ]);
        $this->assertSame(0, DamagedStockReturn::count());
        $this->assertSame(0, DamagedInventory::count());
    }

    public function test_manager_cannot_record_damage_for_another_warehouse(): void
    {
        $manager = $this->warehouseManager();
        $this->managedWarehouse($manager);
        $otherWarehouse = Warehouse::factory()->create();
        $productType = $this->productType();

        $this->inventory($otherWarehouse, $productType, 100, 10);

        try {
            WarehouseDamageService::record([
                'warehouse_id' => $otherWarehouse->id,
                'items' => [
                    ['product_type_id' => $productType->id, 'grammage' => 100, 'quantity' => 1],
                ],
            ], $manager->id);

            $this->fail('Expected the damage report to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('warehouse_id', $e->errors());
        }
    }

    public function test_non_manager_cannot_record_warehouse_damage(): void
    {
        $sales = User::factory()->sales()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = $this->productType();

        $this->inventory($warehouse, $productType, 100, 10);

        try {
            WarehouseDamageService::record([
                'warehouse_id' => $warehouse->id,
                'items' => [
                    ['product_type_id' => $productType->id, 'grammage' => 100, 'quantity' => 1],
                ],
            ], $sales->id);

            $this->fail('Expected the damage report to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('warehouse_id', $e->errors());
        }
    }
}
