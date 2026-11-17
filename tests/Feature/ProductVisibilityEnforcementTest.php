<?php

namespace Tests\Feature;

use App\Enums\StockTransferStatus;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\StockTransfer;
use App\Models\TrialOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesRecordService;
use App\Services\StockTransferService;
use App\Services\TrialOrderService;
use App\Services\WarehouseReturnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProductVisibilityEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_dispatch_to_agent_rejects_warehouse_only_grammage(): void
    {
        $warehouse = Warehouse::factory()->create();
        $dispatcher = User::factory()->warehouseManager()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Warehouse Only Dispatch');

        $transfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $agent->id,
            'requested_by' => $agent->id,
            'status' => StockTransferStatus::Requested,
        ]);

        $transfer->items()->create([
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('not available to agents');

        StockTransferService::dispatchByWarehouse($transfer, $dispatcher->id);
    }

    public function test_warehouse_dispatch_to_agent_allows_agents_only_grammage(): void
    {
        $warehouse = Warehouse::factory()->create();
        $dispatcher = User::factory()->warehouseManager()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = $this->productTypeWithVisibility('agents', 'Agents Only Dispatch');

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 20,
        ]);

        $transfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $agent->id,
            'requested_by' => $agent->id,
            'status' => StockTransferStatus::Requested,
        ]);

        $transfer->items()->create([
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        StockTransferService::dispatchByWarehouse($transfer, $dispatcher->id);

        $this->assertSame(StockTransferStatus::Dispatched, $transfer->fresh()->status);
        $this->assertSame(15, Inventory::where('warehouse_id', $warehouse->id)->value('quantity'));
    }

    public function test_warehouse_dispatch_to_warehouse_allows_warehouse_only_grammage(): void
    {
        $fromWarehouse = Warehouse::factory()->create();
        $toWarehouse = Warehouse::factory()->create();
        $dispatcher = User::factory()->warehouseManager()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Warehouse To Warehouse');

        Inventory::create([
            'warehouse_id' => $fromWarehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 20,
        ]);

        $transfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $fromWarehouse->id,
            'to_warehouse_id' => $toWarehouse->id,
            'to_agent_id' => null,
            'requested_by' => $dispatcher->id,
            'status' => StockTransferStatus::Requested,
        ]);

        $transfer->items()->create([
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        StockTransferService::dispatchByWarehouse($transfer, $dispatcher->id);

        $this->assertSame(StockTransferStatus::Dispatched, $transfer->fresh()->status);
    }

    public function test_approving_agent_transfer_rejects_warehouse_only_grammage(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Approval Rejection');

        $transfer = StockTransfer::factory()->create([
            'to_agent_id' => $agent->id,
            'requested_by' => $agent->id,
            'status' => StockTransferStatus::Requested,
        ]);

        $transfer->items()->create([
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        $this->actingAs($supervisor);

        $this->expectException(ValidationException::class);

        StockTransferService::approve($transfer);

        $this->assertSame(StockTransferStatus::Requested, $transfer->fresh()->status);
    }

    public function test_collecting_from_agent_rejects_warehouse_only_grammage(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Collection Rejection');

        $transfer = StockTransfer::factory()->create([
            'from_agent_id' => $agent->id,
            'to_agent_id' => null,
            'status' => StockTransferStatus::Draft,
        ]);

        $this->expectException(ValidationException::class);

        StockTransferService::collect($transfer, [
            [
                'product_type_id' => $productType->id,
                'grammage' => 100,
                'quantity' => 5,
            ],
        ]);
    }

    public function test_held_sale_rejects_warehouse_only_grammage(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();

        $this->actingAs($agent);

        $this->expectException(ValidationException::class);

        SalesRecordService::submitSale([
            'stock_source' => 'held',
            'products' => [
                [
                    'product_name' => 'Held Sale Rejection',
                    'grammage' => 100,
                    'quantity' => 1,
                ],
            ],
        ], $agent->id);
    }

    public function test_warehouse_fulfilled_sale_rejects_warehouse_only_grammage(): void
    {
        $agent = User::factory()->openMarket()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Fulfilled Sale Rejection');

        $this->actingAs($agent);

        $this->expectException(ValidationException::class);

        SalesRecordService::submitSale([
            'stock_source' => 'warehouse',
            'warehouse_id' => $warehouse->id,
            'products' => [
                [
                    'product_name' => $productType->name,
                    'grammage' => 100,
                    'quantity' => 1,
                ],
            ],
        ], $agent->id);
    }

    public function test_trial_order_approval_rejects_warehouse_only_grammage(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Trial Rejection');

        $order = TrialOrder::factory()->create([
            'agent_id' => $agent->id,
            'products' => [
                [
                    'product_name' => $productType->name,
                    'grammage' => '100g',
                    'quantity' => 1,
                ],
            ],
        ]);

        $this->expectException(ValidationException::class);

        (new TrialOrderService)->approveByAccountant($order, null);
    }

    public function test_warehouse_return_rejects_warehouse_only_grammage(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = $this->productTypeWithVisibility('warehouses', 'Return Rejection');

        $this->expectException(ValidationException::class);

        WarehouseReturnService::submit([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 1,
            'reason' => 'Unsold stock',
        ], $agent->id);
    }

    private function productTypeWithVisibility(string $visibility, string $name): ProductType
    {
        return ProductType::factory()->create([
            'name' => $name,
            'available_grammages' => [
                [
                    'grammage' => 100,
                    'carton_quantity' => 10,
                    'display_unit' => 'g',
                    'packaging' => 'carton',
                    'visibility' => $visibility,
                ],
            ],
        ]);
    }
}
