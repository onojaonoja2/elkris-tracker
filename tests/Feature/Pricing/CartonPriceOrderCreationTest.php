<?php

namespace Tests\Feature\Pricing;

use App\Filament\Pages\SalesOrdersDashboard;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\User;
use App\Services\SalesRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CartonPriceOrderCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_initiate_order_persists_cartons_pieces_and_uses_the_system_carton_price(): void
    {
        $priceList = PriceList::factory()->default()->create();

        $productType = ProductType::factory()->create([
            'name' => 'Order Creation Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 20],
            ],
        ]);

        PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $productType->id,
            'grammage' => 1000,
            'unit_price' => 1000,
            'carton_price' => 12000,
            'effective_from' => now()->subDay(),
        ]);

        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($sales);

        Livewire::test(SalesOrdersDashboard::class)
            ->mountAction('initiateOrder')
            ->fillForm([
                'customer_id' => $customer->id,
                'stock_source' => 'held',
            ])
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $productType->id,
                'grammage' => '1000',
                'cartons' => 2,
                'pieces' => 3,
                'quantity' => 43,
                'price' => 1000,
            ]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::latest('id')->firstOrFail();
        $product = $order->products()->firstOrFail();

        $this->assertSame(2, $product->cartons);
        $this->assertSame(3, $product->pieces);
        $this->assertSame(20, $product->carton_quantity);
        $this->assertSame(43, $product->quantity);
        $this->assertSame('12000.00', $product->carton_price);
        $this->assertSame(27000.0, (float) $order->total_price);
    }

    public function test_initiate_order_derives_unit_price_when_only_carton_price_is_entered(): void
    {
        $productType = ProductType::factory()->create([
            'name' => 'Derived Order Flour',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10],
            ],
        ]);

        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($sales);

        Livewire::test(SalesOrdersDashboard::class)
            ->mountAction('initiateOrder')
            ->fillForm([
                'customer_id' => $customer->id,
                'stock_source' => 'held',
            ])
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $productType->id,
                'grammage' => '100',
                'cartons' => 2,
                'pieces' => 0,
                'quantity' => 20,
                'carton_quantity' => 10,
                'carton_price' => 1000,
                'price' => null,
            ]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::latest('id')->firstOrFail();
        $product = $order->products()->firstOrFail();

        $this->assertSame(100.0, (float) $product->price);
        $this->assertSame(1000.0, (float) $product->carton_price);
        $this->assertSame(2000.0, (float) $order->total_price);
    }

    public function test_sales_user_can_manually_enter_carton_price_on_new_order(): void
    {
        $productType = ProductType::factory()->create([
            'name' => 'Manual Carton Order Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 20],
            ],
        ]);

        $sales = User::factory()->sales()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($sales);

        Livewire::test(SalesOrdersDashboard::class)
            ->mountAction('initiateOrder')
            ->fillForm([
                'customer_id' => $customer->id,
                'stock_source' => 'held',
            ])
            ->set('mountedActions.0.data.items', [[
                'product_type_id' => $productType->id,
                'grammage' => '1000',
                'cartons' => 2,
                'pieces' => 3,
                'quantity' => 43,
                'carton_quantity' => 20,
                'price' => 1000,
                'carton_price' => 15000,
            ]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::latest('id')->firstOrFail();
        $product = $order->products()->firstOrFail();

        $this->assertSame('15000.00', $product->carton_price);
        $this->assertSame(33000.0, (float) $order->total_price);
    }

    public function test_sales_record_service_derives_unit_price_from_carton_price_when_missing(): void
    {
        $rep = User::factory()->rep()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Derived Sale Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10],
            ],
        ]);

        AgentStock::create([
            'user_id' => $rep->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 100,
            'quantity' => 20,
        ]);

        $record = SalesRecordService::submitSale([
            'stock_source' => 'held',
            'products' => [[
                'product_name' => $productType->name,
                'grammage' => 100,
                'quantity' => 20,
                'cartons' => 2,
                'pieces' => 0,
                'carton_quantity' => 10,
                'carton_price' => 1000,
            ]],
        ], $rep->id);

        $this->assertSame(100.0, (float) $record->products[0]['price']);
        $this->assertSame(2000.0, (float) $record->total_value);
    }
}
