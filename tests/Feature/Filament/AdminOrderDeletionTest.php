<?php

namespace Tests\Feature\Filament;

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

    public function test_non_admin_cannot_see_the_delete_action(): void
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

    public function test_only_admin_has_order_delete_authorization(): void
    {
        $order = Order::factory()->create();

        $this->actingAs(User::factory()->admin()->create());
        $this->assertTrue(OrderResource::canDeleteAny());
        $this->assertTrue(OrderResource::canDelete($order));

        $this->actingAs(User::factory()->manager()->create());
        $this->assertFalse(OrderResource::canDeleteAny());
        $this->assertFalse(OrderResource::canDelete($order));

        $this->actingAs(User::factory()->sales()->create());
        $this->assertFalse(OrderResource::canDeleteAny());
        $this->assertFalse(OrderResource::canDelete($order));
    }
}
