<?php

namespace Tests\Feature\Pricing;

use App\Filament\Pages\SalesOrdersDashboard;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\User;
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
}
