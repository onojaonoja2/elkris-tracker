<?php

namespace Tests\Feature\Services;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\User;
use App\Services\OrderAssignmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OrderAssignmentStockGateTest extends TestCase
{
    use RefreshDatabase;

    private function makePendingOrder(User $creator, ProductType $productType, int $quantity = 4): Order
    {
        $order = Order::factory()->create([
            'customer_id' => Customer::factory()->create()->id,
            'user_id' => $creator->id,
            'status' => OrderStatus::Pending,
            'assigned_to' => null,
            'assignment_status' => AssignmentStatus::None,
        ]);

        $order->products()->create([
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => $quantity,
            'price' => 2500,
        ]);

        return $order->refresh();
    }

    public function test_order_cannot_be_assigned_to_csr_without_stock(): void
    {
        $lead = User::factory()->lead()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $order = $this->makePendingOrder($lead, $productType);

        try {
            OrderAssignmentService::assignToCsr($order, $csr);
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock', $exception->errors());
            $this->assertStringContainsString('required 4, available 0', $exception->errors()['stock'][0]);
        }

        $order->refresh();

        $this->assertNull($order->assigned_to);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(AssignmentStatus::None, $order->assignment_status);
    }

    public function test_order_cannot_be_assigned_when_csr_stock_is_short(): void
    {
        $lead = User::factory()->lead()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $order = $this->makePendingOrder($lead, $productType);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => 3,
        ]);

        $this->expectException(ValidationException::class);

        OrderAssignmentService::assignToCsr($order, $csr);
    }

    public function test_order_can_be_assigned_when_csr_has_enough_stock(): void
    {
        $lead = User::factory()->lead()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $order = $this->makePendingOrder($lead, $productType);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => 4,
        ]);

        OrderAssignmentService::assignToCsr($order, $csr);

        $order->refresh();

        $this->assertSame($csr->id, $order->assigned_to);
        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame(AssignmentStatus::Assigned, $order->assignment_status);
    }

    public function test_acceptance_is_blocked_if_stock_was_removed_after_assignment(): void
    {
        $lead = User::factory()->lead()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $order = $this->makePendingOrder($lead, $productType);

        $stock = AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => 4,
        ]);

        OrderAssignmentService::assignToCsr($order, $csr);

        $stock->update(['quantity' => 1]);

        try {
            OrderAssignmentService::acceptAssignment($order->fresh());
            $this->fail('Expected a validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('stock', $exception->errors());
        }

        $this->assertSame(AssignmentStatus::Assigned, $order->fresh()->assignment_status);
    }

    public function test_repeated_product_lines_are_checked_together(): void
    {
        $lead = User::factory()->lead()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $order = $this->makePendingOrder($lead, $productType, 1);

        $order->products()->create([
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => 4,
            'price' => 2500,
        ]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => 4,
        ]);

        $this->assertFalse(OrderAssignmentService::hasSufficientStock($csr, $order->refresh()));

        $this->expectException(ValidationException::class);

        OrderAssignmentService::assignToCsr($order, $csr);
    }

    public function test_free_promotion_units_count_towards_required_stock(): void
    {
        $lead = User::factory()->lead()->create();
        $csr = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $order = $this->makePendingOrder($lead, $productType, 4);

        $order->products()->update(['free_quantity' => 2]);

        AgentStock::factory()->create([
            'user_id' => $csr->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 650,
            'quantity' => 5,
        ]);

        $this->assertFalse(OrderAssignmentService::hasSufficientStock($csr, $order->refresh()));
    }
}
