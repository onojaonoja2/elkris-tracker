<?php

namespace Tests\Feature\Services;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\StockTransaction;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\OrderDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderDeletionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_pending_order_purges_all_related_records_and_files(): void
    {
        Storage::fake('s3');
        Storage::fake('local');

        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Ora herbal mix']);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $sales->id,
            'status' => 'pending',
            'payment_proof_path' => 'receipts/payment-proofs/proof.png',
        ]);

        Storage::disk('s3')->put($order->payment_proof_path, 'proof');

        $product = Product::create([
            'order_id' => $order->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 3,
            'price' => 1000,
        ]);

        $transfer = StockTransfer::create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $sales->id,
            'requested_by' => $admin->id,
            'order_id' => $order->id,
            'status' => 'requested',
            'source_type' => 'sales_order',
            'source_name' => "Order #{$order->id}",
            'dispatch_papers_path' => json_encode(['dispatch-papers/order.pdf']),
        ]);

        Storage::disk('local')->put('dispatch-papers/order.pdf', 'papers');

        StockTransferItem::create([
            'stock_transfer_id' => $transfer->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $this->insertAudit(Order::class, $order->id);
        $this->insertAudit(StockTransfer::class, $transfer->id);
        $this->insertAudit(Order::class, $order->id + 1000);

        $this->insertNotification('order', $order->id, $sales);
        $this->insertNotification('stock_transfer', $transfer->id, $sales);
        $this->insertNotification('order', $order->id + 1000, $sales);

        $this->insertStockTransaction($sales, 'Order #'.$order->id.' delivery', $productType->name, 3);
        $this->insertStockTransaction($sales, 'Dispatched to Agent #'.$sales->id.' (Order #'.$order->id.')', $productType->name, 3);
        $this->insertStockTransaction($sales, 'Order #'.($order->id + 1000).' delivery', $productType->name, 1);

        OrderDeletionService::delete($order, $admin->id);

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertDatabaseMissing('stock_transfers', ['id' => $transfer->id]);
        $this->assertDatabaseMissing('stock_transfer_items', ['stock_transfer_id' => $transfer->id]);

        $this->assertDatabaseMissing('audits', [
            'auditable_type' => Order::class,
            'auditable_id' => $order->id,
        ]);
        $this->assertDatabaseMissing('audits', [
            'auditable_type' => StockTransfer::class,
            'auditable_id' => $transfer->id,
        ]);
        $this->assertDatabaseHas('audits', [
            'auditable_type' => Order::class,
            'auditable_id' => $order->id + 1000,
        ]);

        $this->assertDatabaseMissing('notifications', ['data' => json_encode([
            'resource_type' => 'order',
            'resource_id' => $order->id,
        ])]);
        $this->assertDatabaseMissing('notifications', ['data' => json_encode([
            'resource_type' => 'stock_transfer',
            'resource_id' => $transfer->id,
        ])]);
        $this->assertDatabaseHas('notifications', ['data' => json_encode([
            'resource_type' => 'order',
            'resource_id' => $order->id + 1000,
        ])]);

        $this->assertDatabaseMissing('stock_transactions', [
            'disbursed_to' => 'Order #'.$order->id.' delivery',
        ]);
        $this->assertDatabaseMissing('stock_transactions', [
            'disbursed_to' => 'Dispatched to Agent #'.$sales->id.' (Order #'.$order->id.')',
        ]);
        $this->assertDatabaseHas('stock_transactions', [
            'disbursed_to' => 'Order #'.($order->id + 1000).' delivery',
        ]);

        Storage::disk('s3')->assertMissing($order->payment_proof_path);
        Storage::disk('local')->assertMissing('dispatch-papers/order.pdf');
    }

    public function test_deleting_delivered_order_reverses_agent_stock_balance_and_lifetime_purchases(): void
    {
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Ora herbal mix']);

        User::whereKey($sales->id)->update(['stock_balance' => 500]);

        $customer->update([
            'lifetime_purchases' => [
                'Ora herbal mix - 100g' => 5,
                'African bitters - 200g' => 2,
            ],
        ]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $sales->id,
            'assigned_to' => $sales->id,
            'assignment_status' => AssignmentStatus::Delivered->value,
            'status' => OrderStatus::Delivered->value,
            'total_price' => 1500,
        ]);

        Product::create([
            'order_id' => $order->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 3,
            'price' => 500,
        ]);

        AgentStock::create([
            'user_id' => $sales->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        OrderDeletionService::delete($order, $admin->id);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $sales->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 3,
        ]);

        $this->assertSame(0.0, (float) $sales->fresh()->stock_balance);

        $this->assertSame([
            'Ora herbal mix - 100g' => 2,
            'African bitters - 200g' => 2,
        ], $customer->fresh()->lifetime_purchases);
    }

    public function test_deleting_delivered_order_restores_warehouse_stock_for_linked_dispatch(): void
    {
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Ora herbal mix']);

        User::whereKey($sales->id)->update(['stock_balance' => 500]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $sales->id,
            'assigned_to' => $sales->id,
            'assignment_status' => AssignmentStatus::Delivered->value,
            'status' => OrderStatus::Delivered->value,
            'total_price' => 1000,
        ]);

        Product::create([
            'order_id' => $order->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 4,
            'price' => 250,
        ]);

        AgentStock::create([
            'user_id' => $sales->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 6,
        ]);

        $transfer = StockTransfer::create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $sales->id,
            'requested_by' => $admin->id,
            'order_id' => $order->id,
            'status' => 'received',
            'source_type' => 'sales_order',
            'source_name' => "Order #{$order->id}",
        ]);

        StockTransferItem::create([
            'stock_transfer_id' => $transfer->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        OrderDeletionService::delete($order, $admin->id);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $sales->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 0,
        ]);

        $this->assertSame(0.0, (float) $sales->fresh()->stock_balance);
    }

    public function test_deletion_aborts_when_destination_agent_cannot_cover_transfer_reversal(): void
    {
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Ora herbal mix']);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $sales->id,
            'status' => 'pending',
        ]);

        AgentStock::create([
            'user_id' => $sales->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 1,
        ]);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $transfer = StockTransfer::create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $sales->id,
            'requested_by' => $admin->id,
            'order_id' => $order->id,
            'status' => 'dispatched',
            'source_type' => 'sales_order',
            'source_name' => "Order #{$order->id}",
        ]);

        StockTransferItem::create([
            'stock_transfer_id' => $transfer->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        try {
            OrderDeletionService::delete($order, $admin->id);
            $this->fail('Expected the deletion to abort.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $sales->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 1,
        ]);
    }

    public function test_non_admin_cannot_delete_an_order(): void
    {
        $sales = User::factory()->sales()->create();
        $order = Order::factory()->create(['user_id' => $sales->id]);

        try {
            OrderDeletionService::delete($order, $sales->id);
            $this->fail('Expected the deletion to be denied.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
    }

    public function test_rep_can_delete_their_own_undelivered_order(): void
    {
        $rep = User::factory()->rep()->create();
        $order = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Dispatched,
        ]);

        OrderDeletionService::delete($order, $rep->id);

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    }

    public function test_lead_can_delete_their_own_undelivered_order(): void
    {
        $lead = User::factory()->lead()->create();
        $order = Order::factory()->create([
            'user_id' => $lead->id,
            'status' => OrderStatus::Assigned,
        ]);

        OrderDeletionService::delete($order, $lead->id);

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    }

    public function test_rep_cannot_delete_another_users_order(): void
    {
        $owner = User::factory()->rep()->create();
        $otherRep = User::factory()->rep()->create();
        $order = Order::factory()->create([
            'user_id' => $owner->id,
            'status' => OrderStatus::Pending,
        ]);

        try {
            OrderDeletionService::delete($order, $otherRep->id);
            $this->fail('Expected the deletion to be denied.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('order', $e->errors());
        }

        $this->assertDatabaseHas('orders', ['id' => $order->id]);
    }

    public function test_rep_cannot_delete_delivered_cancelled_or_migrated_orders(): void
    {
        $rep = User::factory()->rep()->create();

        $delivered = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Delivered,
        ]);
        $cancelled = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Cancelled,
        ]);
        $migrated = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Pending,
            'is_migrated_order' => true,
        ]);

        foreach ([$delivered, $cancelled, $migrated] as $order) {
            try {
                OrderDeletionService::delete($order, $rep->id);
                $this->fail('Expected the deletion to be denied.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('order', $e->errors());
            }

            $this->assertDatabaseHas('orders', ['id' => $order->id]);
        }
    }

    protected function insertAudit(string $auditableType, int $auditableId): void
    {
        DB::table('audits')->insert([
            'event' => 'created',
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function insertNotification(string $resourceType, int $resourceId, User $notifiable): void
    {
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\NewSubmissionNotification',
            'notifiable_type' => User::class,
            'notifiable_id' => $notifiable->id,
            'data' => json_encode([
                'resource_type' => $resourceType,
                'resource_id' => $resourceId,
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function insertStockTransaction(User $user, string $disbursedTo, string $productName, int $quantity): void
    {
        StockTransaction::create([
            'type' => 'disbursed',
            'transaction_date' => now()->toDateString(),
            'product_name' => $productName,
            'grammage' => 100,
            'quantity' => $quantity,
            'disbursed_to' => $disbursedTo,
            'user_id' => $user->id,
        ]);
    }
}
