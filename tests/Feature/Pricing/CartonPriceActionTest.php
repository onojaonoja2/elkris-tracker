<?php

namespace Tests\Feature\Pricing;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Filament\Resources\SalesRecords\Pages\ListSalesRecords;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CartonPriceActionTest extends TestCase
{
    use RefreshDatabase;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->productType = ProductType::factory()->create([
            'name' => 'Action Test Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 20],
            ],
        ]);
    }

    public function test_accountant_can_adjust_an_order_carton_price_from_the_order_table(): void
    {
        $order = Order::factory()->create();
        $line = $order->products()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 1000,
            'quantity' => 43,
            'cartons' => 2,
            'pieces' => 3,
            'carton_quantity' => 20,
            'price' => 1000,
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        $component = Livewire::test(ManageOrders::class)
            ->assertTableActionVisible('adjustCartonPrice', $order->id)
            ->mountAction(TestAction::make('adjustCartonPrice')->table($order));

        $pricesKey = array_key_first($component->get('mountedActions.0.data.prices'));

        $component->set("mountedActions.0.data.prices.{$pricesKey}.carton_price", 12000);

        $component->callMountedAction()->assertNotified('Carton prices updated');

        $this->assertSame(27000.0, (float) $order->fresh()->total_price);
    }

    public function test_sales_can_see_and_adjust_the_order_carton_price_action(): void
    {
        $order = Order::factory()->create(['total_price' => 43000]);
        $line = $order->products()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 1000,
            'quantity' => 43,
            'cartons' => 2,
            'pieces' => 3,
            'carton_quantity' => 20,
            'price' => 1000,
        ]);

        $this->actingAs(User::factory()->sales()->create());

        $component = Livewire::test(ManageOrders::class)
            ->assertTableActionVisible('adjustCartonPrice', $order->id)
            ->mountAction(TestAction::make('adjustCartonPrice')->table($order));

        $pricesKey = array_key_first($component->get('mountedActions.0.data.prices'));
        $component
            ->set("mountedActions.0.data.prices.{$pricesKey}.carton_price", 12000)
            ->callMountedAction()
            ->assertNotified('Carton prices updated');

        $this->assertSame('12000.00', $line->fresh()->carton_price);
        $this->assertSame(27000.0, (float) $order->fresh()->total_price);
    }

    public function test_delivered_orders_hide_the_carton_price_action(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Delivered]);
        $order->products()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 1000,
            'quantity' => 10,
            'price' => 1000,
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(ManageOrders::class)
            ->assertTableActionHidden('adjustCartonPrice', $order->id);
    }

    public function test_accountant_can_adjust_a_sales_record_carton_price_from_the_table(): void
    {
        $record = SalesRecord::factory()->create([
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 1000,
                'quantity' => 43,
                'cartons' => 2,
                'pieces' => 3,
                'carton_quantity' => 20,
                'price' => 1000,
            ]],
            'total_value' => 43000,
            'status' => 'pending',
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        $component = Livewire::test(ListSalesRecords::class)
            ->assertTableActionVisible('adjustCartonPrice', $record->id)
            ->mountAction(TestAction::make('adjustCartonPrice')->table($record));

        $pricesKey = array_key_first($component->get('mountedActions.0.data.prices'));

        $component
            ->set("mountedActions.0.data.prices.{$pricesKey}.carton_price", 12000)
            ->callMountedAction()
            ->assertNotified('Carton prices updated');

        $this->assertSame('27000.00', $record->fresh()->total_value);
    }

    public function test_locked_sales_records_hide_the_carton_price_action(): void
    {
        $record = SalesRecord::factory()->approved()->create([
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 1000,
                'quantity' => 43,
                'price' => 1000,
            ]],
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(ListSalesRecords::class)
            ->assertTableActionHidden('adjustCartonPrice', $record->id);
    }
}
