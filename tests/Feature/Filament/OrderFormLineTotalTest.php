<?php

namespace Tests\Feature\Filament;

use App\Enums\OrderStatus;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class OrderFormLineTotalTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_edit_form_recalculates_line_total_when_filling(): void
    {
        $admin = User::factory()->admin()->create();
        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Line Total Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 1],
            ],
        ]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $sales->id,
            'status' => OrderStatus::Pending,
            'total_price' => 2000,
        ]);

        $product = Product::create([
            'order_id' => $order->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 2,
            'price' => 1000,
        ]);

        $this->actingAs($admin);

        Livewire::test(ManageOrders::class)
            ->mountTableAction('edit', $order->id)
            ->assertSet("mountedActions.0.data.products.record-{$product->id}.line_total", 2000.0);
    }

    public function test_portfolio_order_edit_form_recalculates_line_total_when_filling(): void
    {
        $rep = User::factory()->rep()->create();
        $customer = Customer::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Portfolio Line Total Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 1],
            ],
        ]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'user_id' => $rep->id,
            'status' => OrderStatus::Pending,
            'total_price' => 2000,
        ]);

        $product = Product::create([
            'order_id' => $order->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 2,
            'price' => 1000,
        ]);

        $this->actingAs($rep);

        Livewire::test(OrdersRelationManager::class, [
            'ownerRecord' => $customer,
            'pageClass' => EditCustomer::class,
        ])
            ->mountTableAction('edit', $order->id)
            ->assertSet("mountedActions.0.data.products.record-{$product->id}.line_total", 2000.0);
    }
}
