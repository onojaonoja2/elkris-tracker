<?php

namespace Tests\Feature\StockTransfers;

use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Filament\Resources\StockTransfers\Pages\ListStockTransfers;
use App\Filament\Widgets\WarehouseOutgoingDispatchesWidget;
use App\Models\AgentStock;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class StockTransferCancelTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private Warehouse $warehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->warehouseManager()->create();
        $this->warehouse = Warehouse::factory()->create(['manager_id' => $this->manager->id]);
        $this->productType = ProductType::factory()->create([
            'name' => 'Cancel Test Product',
            'available_grammages' => [100],
        ]);

        Inventory::factory()->create([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
    }

    private function makeTransfer(array $attributes = [], int $quantity = 4): StockTransfer
    {
        $transfer = StockTransfer::create(array_merge([
            'from_warehouse_id' => $this->warehouse->id,
            'dispatched_by' => $this->manager->id,
            'requested_by' => $this->manager->id,
            'status' => StockTransferStatus::Dispatched,
            'source_type' => 'warehouse',
            'source_name' => 'Test dispatch',
        ], $attributes));

        $transfer->items()->create([
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => $quantity,
        ]);

        return $transfer;
    }

    private function warehouseQuantity(): int
    {
        return (int) Inventory::where([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
        ])->value('quantity');
    }

    public function test_warehouse_manager_cancels_dispatch_from_widget_and_stock_returns(): void
    {
        Inventory::where([
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
        ])->decrement('quantity', 4);

        $transfer = $this->makeTransfer();

        $this->actingAs($this->manager);

        Livewire::test(WarehouseOutgoingDispatchesWidget::class)
            ->assertCanSeeTableRecords([$transfer])
            ->callTableAction('cancelDispatch', $transfer->id, ['reason' => 'Truck did not leave']);

        $this->assertSame(StockTransferStatus::Cancelled, $transfer->fresh()->status);
        $this->assertSame('Truck did not leave', $transfer->fresh()->rejection_reason);
        $this->assertSame(10, $this->warehouseQuantity());

        $this->assertDatabaseHas('stock_transactions', [
            'type' => 'received',
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);
    }

    public function test_cancelling_a_requested_transfer_leaves_inventory_unchanged(): void
    {
        $transfer = $this->makeTransfer(['status' => StockTransferStatus::Requested]);

        $this->actingAs($this->manager);

        Livewire::test(ListStockTransfers::class)
            ->callTableAction('cancel', $transfer->id, ['rejection_reason' => 'No longer needed']);

        $this->assertSame(StockTransferStatus::Cancelled, $transfer->fresh()->status);
        $this->assertSame(10, $this->warehouseQuantity());
        $this->assertDatabaseMissing('stock_transactions', [
            'type' => 'received',
            'warehouse_id' => $this->warehouse->id,
        ]);
    }

    public function test_cancelling_dispatched_sales_order_transfer_reverses_agent_allocation(): void
    {
        $agent = User::factory()->sales()->create();

        $transfer = $this->makeTransfer([
            'status' => StockTransferStatus::Requested,
            'to_agent_id' => $agent->id,
            'source_type' => 'sales_order',
        ]);

        StockTransferService::dispatchByWarehouse($transfer, $this->manager->id);

        $this->assertSame(6, $this->warehouseQuantity());
        $this->assertSame(4, (int) AgentStock::where('user_id', $agent->id)->value('quantity'));

        StockTransferService::cancel($transfer->fresh(), 'Order rerouted', $this->manager->id);

        $this->assertSame(StockTransferStatus::Cancelled, $transfer->fresh()->status);
        $this->assertSame(10, $this->warehouseQuantity());
        $this->assertSame(0, (int) AgentStock::where('user_id', $agent->id)->value('quantity'));
    }

    public function test_cancel_blocks_when_linked_order_is_already_delivered(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);

        $transfer = $this->makeTransfer([
            'order_id' => $order->id,
            'source_type' => 'sales_order',
        ]);

        $order->update(['status' => OrderStatus::Delivered]);

        $this->expectException(ValidationException::class);

        StockTransferService::cancel($transfer, 'Too late', $this->manager->id);
    }

    public function test_cancel_blocks_when_agent_has_already_used_the_stock(): void
    {
        $agent = User::factory()->sales()->create();

        $transfer = $this->makeTransfer([
            'status' => StockTransferStatus::Requested,
            'to_agent_id' => $agent->id,
            'source_type' => 'sales_order',
        ]);

        StockTransferService::dispatchByWarehouse($transfer, $this->manager->id);
        AgentStock::where('user_id', $agent->id)->update(['quantity' => 1]);

        $this->expectException(ValidationException::class);

        StockTransferService::cancel($transfer->fresh(), 'Cannot reverse', $this->manager->id);
    }

    public function test_resource_dispatch_deducts_inventory_and_logs_transaction(): void
    {
        $transfer = $this->makeTransfer([
            'status' => StockTransferStatus::Approved,
            'dispatched_by' => null,
        ]);

        $this->actingAs($this->manager);

        Livewire::test(ListStockTransfers::class)
            ->callTableAction('dispatch', $transfer->id);

        $this->assertSame(StockTransferStatus::Dispatched, $transfer->fresh()->status);
        $this->assertSame(6, $this->warehouseQuantity());
        $this->assertDatabaseHas('stock_transactions', [
            'type' => 'disbursed',
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'quantity' => 4,
        ]);
    }

    public function test_receiving_a_dispatched_transfer_does_not_deduct_warehouse_twice(): void
    {
        $agent = User::factory()->sales()->create();

        $transfer = $this->makeTransfer([
            'status' => StockTransferStatus::Requested,
            'to_agent_id' => $agent->id,
            'source_type' => 'warehouse',
        ]);

        StockTransferService::dispatchByWarehouse($transfer, $this->manager->id);
        $this->assertSame(6, $this->warehouseQuantity());

        $item = $transfer->items()->first();

        $this->actingAs($agent);

        StockTransferService::receive($transfer->fresh(), [[
            'item_id' => $item->id,
            'accepted_quantity' => 4,
            'rejected_quantity' => 0,
        ]]);

        $this->assertSame(6, $this->warehouseQuantity());
        $this->assertSame(4, (int) AgentStock::where('user_id', $agent->id)->value('quantity'));
    }

    public function test_receiving_a_pending_request_still_deducts_source_inventory(): void
    {
        $destination = Warehouse::factory()->create();

        $transfer = $this->makeTransfer([
            'status' => StockTransferStatus::Requested,
            'to_warehouse_id' => $destination->id,
        ]);

        $item = $transfer->items()->first();

        $this->actingAs($this->manager);

        StockTransferService::receive($transfer->fresh(), [[
            'item_id' => $item->id,
            'accepted_quantity' => 4,
            'rejected_quantity' => 0,
        ]]);

        $this->assertSame(6, $this->warehouseQuantity());
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $destination->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);
    }
}
