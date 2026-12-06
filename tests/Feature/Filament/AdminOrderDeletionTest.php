<?php

namespace Tests\Feature\Filament;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOrderDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_an_order_from_the_orders_table(): void
    {
        $admin = User::factory()->admin()->create();
        $order = Order::factory()->create();

        $this->actingAs($admin);

        Livewire::test(ManageOrders::class)
            ->callTableAction('delete', $order->id)
            ->assertNotified();

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    }

    public function test_non_admin_non_owner_cannot_see_the_delete_action(): void
    {
        $sales = User::factory()->sales()->create();
        $order = Order::factory()->create(['user_id' => $sales->id]);

        $this->actingAs($sales);

        Livewire::test(ManageOrders::class)
            ->assertTableActionHidden('delete', $order->id);
    }

    public function test_admin_can_bulk_delete_orders(): void
    {
        $admin = User::factory()->admin()->create();
        $orders = Order::factory()->count(2)->create();

        $this->actingAs($admin);

        Livewire::test(ManageOrders::class)
            ->callTableBulkAction('deleteOrders', $orders)
            ->assertNotified();

        foreach ($orders as $order) {
            $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        }
    }

    public function test_delete_authorization_is_limited_to_admin_and_the_owning_rep_or_lead(): void
    {
        $rep = User::factory()->rep()->create();
        $lead = User::factory()->lead()->create();
        $otherRep = User::factory()->rep()->create();
        $order = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Pending,
        ]);

        $this->actingAs(User::factory()->admin()->create());
        $this->assertTrue(OrderResource::canDeleteAny());
        $this->assertTrue(OrderResource::canDelete($order));

        $this->actingAs($rep);
        $this->assertFalse(OrderResource::canDeleteAny());
        $this->assertTrue(OrderResource::canDelete($order));

        $this->actingAs($lead);
        $this->assertFalse(OrderResource::canDelete($order));

        $this->actingAs($otherRep);
        $this->assertFalse(OrderResource::canDelete($order));

        $this->actingAs(User::factory()->manager()->create());
        $this->assertFalse(OrderResource::canDelete($order));

        $this->actingAs(User::factory()->sales()->create());
        $this->assertFalse(OrderResource::canDelete($order));
    }

    public function test_rep_can_delete_their_own_pending_order(): void
    {
        $rep = User::factory()->rep()->create();
        $order = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Pending,
        ]);

        $this->actingAs($rep);

        Livewire::test(ManageOrders::class)
            ->assertTableActionVisible('delete', $order->id)
            ->callTableAction('delete', $order->id)
            ->assertNotified();

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    }

    public function test_lead_can_delete_their_own_assigned_order(): void
    {
        $lead = User::factory()->lead()->create();
        $order = Order::factory()->create([
            'user_id' => $lead->id,
            'status' => OrderStatus::Assigned,
        ]);

        $this->actingAs($lead);

        Livewire::test(ManageOrders::class)
            ->assertTableActionVisible('delete', $order->id)
            ->callTableAction('delete', $order->id)
            ->assertNotified();

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
    }

    public function test_rep_can_delete_their_own_dispatched_order(): void
    {
        $rep = User::factory()->rep()->create();
        $order = Order::factory()->create([
            'user_id' => $rep->id,
            'status' => OrderStatus::Dispatched,
        ]);

        $this->actingAs($rep);

        Livewire::test(ManageOrders::class)
            ->assertTableActionVisible('delete', $order->id)
            ->callTableAction('delete', $order->id)
            ->assertNotified();

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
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

        $this->actingAs($rep);

        $this->assertFalse(OrderResource::canDelete($delivered));
        $this->assertFalse(OrderResource::canDelete($cancelled));
        $this->assertFalse(OrderResource::canDelete($migrated));

        Livewire::test(ManageOrders::class)
            ->assertTableActionHidden('delete', $delivered->id)
            ->assertTableActionHidden('delete', $cancelled->id)
            ->assertTableActionHidden('delete', $migrated->id);
    }

    public function test_rep_cannot_delete_another_users_order(): void
    {
        $owner = User::factory()->rep()->create();
        $otherRep = User::factory()->rep()->create();
        $order = Order::factory()->create([
            'user_id' => $owner->id,
            'status' => OrderStatus::Pending,
        ]);

        $this->actingAs($otherRep);

        $this->assertFalse(OrderResource::canDelete($order));
    }
}
