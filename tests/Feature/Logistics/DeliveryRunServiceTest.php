<?php

namespace Tests\Feature\Logistics;

use App\Enums\DeliveryRunStatus;
use App\Enums\DeliveryStopStatus;
use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Models\DeliveryRun;
use App\Models\Order;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\DeliveryRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DeliveryRunServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->warehouseManager()->create();
    }

    public function test_it_adds_order_and_transfer_stops_with_sequence_numbers(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        $transfer = StockTransfer::factory()->create(['status' => StockTransferStatus::Approved]);

        $orderStop = DeliveryRunService::addOrderStop($run, $order->id);
        $transferStop = DeliveryRunService::addStockTransferStop($run, $transfer->id);

        $this->assertSame(1, $orderStop->sequence);
        $this->assertSame(Order::class, $orderStop->deliverable_type);
        $this->assertSame(2, $transferStop->sequence);
        $this->assertSame(StockTransfer::class, $transferStop->deliverable_type);
        $this->assertSame(DeliveryStopStatus::Pending, $orderStop->status);
    }

    public function test_it_excludes_orders_and_transfers_already_on_a_run(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);
        $transfer = StockTransfer::factory()->create(['status' => StockTransferStatus::Approved]);

        DeliveryRunService::addOrderStop($run, $order->id);
        DeliveryRunService::addStockTransferStop($run, $transfer->id);

        $this->assertArrayNotHasKey($order->id, DeliveryRunService::eligibleOrders());
        $this->assertArrayNotHasKey($transfer->id, DeliveryRunService::eligibleStockTransfers());

        $this->expectException(ValidationException::class);
        DeliveryRunService::addOrderStop($run, $order->id);
    }

    public function test_it_dispatches_and_auto_completes_a_run_when_all_stops_are_resolved(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);
        $orderStop = DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );
        $transferStop = DeliveryRunService::addStockTransferStop(
            $run,
            StockTransfer::factory()->create(['status' => StockTransferStatus::Approved])->id,
        );

        DeliveryRunService::dispatch($run);
        $this->assertSame(DeliveryRunStatus::Dispatched, $run->fresh()->status);

        DeliveryRunService::markStopDelivered($orderStop, [
            'file_path' => 'delivery-proofs/order-pod.jpg',
            'original_name' => 'order-pod.jpg',
            'received_by_name' => 'Order Receiver',
        ], $this->manager->id);

        $this->assertSame(DeliveryStopStatus::Delivered, $orderStop->fresh()->status);
        $this->assertDatabaseHas('proof_of_deliveries', [
            'delivery_stop_id' => $orderStop->id,
            'received_by_name' => 'Order Receiver',
        ]);
        $this->assertSame(DeliveryRunStatus::Dispatched, $run->fresh()->status);

        DeliveryRunService::markStopFailed($transferStop, 'Recipient unavailable');

        $this->assertSame(DeliveryStopStatus::Failed, $transferStop->fresh()->status);
        $this->assertSame(DeliveryRunStatus::Completed, $run->fresh()->status);
        $this->assertNotNull($run->fresh()->completed_at);
    }

    public function test_it_cannot_complete_a_run_with_pending_stops(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);
        DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );

        DeliveryRunService::dispatch($run);

        $this->expectException(ValidationException::class);

        DeliveryRunService::complete($run);
    }

    public function test_it_cancels_a_planned_or_dispatched_run(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);

        DeliveryRunService::cancel($run, 'Weather conditions');

        $run->refresh();

        $this->assertSame(DeliveryRunStatus::Cancelled, $run->status);
        $this->assertSame('Weather conditions', $run->cancellation_reason);
        $this->assertNotNull($run->cancelled_at);
    }

    public function test_cancelling_a_dispatched_run_returns_pending_stops(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);
        $stop = DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );

        DeliveryRunService::dispatch($run);
        DeliveryRunService::cancel($run, 'Vehicle broke down');

        $this->assertSame(DeliveryStopStatus::Returned, $stop->fresh()->status);
        $this->assertStringContainsString('Vehicle broke down', (string) $stop->fresh()->failure_reason);
    }

    public function test_it_marks_a_stop_returned(): void
    {
        $run = DeliveryRun::factory()->create(['created_by' => $this->manager->id]);
        $stop = DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );

        DeliveryRunService::dispatch($run);
        DeliveryRunService::markStopReturned($stop, 'Customer rejected the delivery');

        $this->assertSame(DeliveryStopStatus::Returned, $stop->fresh()->status);
        $this->assertSame(DeliveryRunStatus::Completed, $run->fresh()->status);
    }
}
