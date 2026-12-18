<?php

namespace Tests\Feature\Pricing;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\OrderPricingService;
use App\Services\SalesRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CartonPriceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private ProductType $productType;

    private PriceList $priceList;

    protected function setUp(): void
    {
        parent::setUp();

        $this->priceList = PriceList::factory()->default()->create();

        $this->productType = ProductType::factory()->create([
            'name' => 'Pricing Workflow Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 20],
            ],
        ]);
    }

    public function test_order_carton_price_updates_the_line_and_order_total(): void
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
            'carton_price' => null,
        ]);

        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        OrderPricingService::setCartonPrices($order, [$line->id => 12000]);

        $this->assertSame('12000.00', $line->fresh()->carton_price);
        $this->assertSame(27000.0, (float) $order->fresh()->total_price);
    }

    public function test_sales_can_set_an_order_carton_price(): void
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

        OrderPricingService::setCartonPrices($order, [$line->id => 12000]);

        $this->assertSame('12000.00', $line->fresh()->carton_price);
        $this->assertSame(27000.0, (float) $order->fresh()->total_price);
    }

    public function test_delivered_orders_cannot_have_carton_prices_changed(): void
    {
        $order = Order::factory()->create(['status' => OrderStatus::Delivered]);
        $line = $order->products()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 1000,
            'quantity' => 43,
            'price' => 1000,
        ]);

        $this->actingAs(User::factory()->manager()->create());

        $this->expectException(ValidationException::class);

        OrderPricingService::setCartonPrices($order, [$line->id => 12000]);
    }

    public function test_legacy_order_lines_use_the_product_carton_quantity_for_carton_pricing(): void
    {
        $order = Order::factory()->create();
        $line = $order->products()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 1000,
            'quantity' => 43,
            'price' => 1000,
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        OrderPricingService::setCartonPrices($order, [$line->id => 12000]);

        $this->assertSame(27000.0, (float) $order->fresh()->total_price);
    }

    public function test_sales_record_carton_price_updates_the_json_and_total(): void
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
                'carton_price' => null,
            ]],
            'total_value' => 43000,
            'status' => 'pending',
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        SalesRecordService::updateCartonPrices($record, [0 => 12000]);

        $record->refresh();

        $this->assertSame(12000.0, (float) $record->products[0]['carton_price']);
        $this->assertSame('27000.00', $record->total_value);
    }

    public function test_sales_record_carton_price_can_fall_back_to_the_system_default(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 1000,
            'carton_price' => 12000,
            'effective_from' => now()->subDay(),
        ]);

        $record = SalesRecord::factory()->create([
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 1000,
                'quantity' => 43,
                'cartons' => 2,
                'pieces' => 3,
                'carton_quantity' => 20,
                'price' => 1000,
                'carton_price' => null,
            ]],
            'total_value' => 43000,
            'status' => 'pending',
        ]);

        $this->actingAs(User::factory()->accountant()->create());

        SalesRecordService::updateCartonPrices($record, [0 => null]);

        $this->assertSame('27000.00', $record->fresh()->total_value);
    }

    public function test_sales_can_set_a_sales_record_carton_price(): void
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

        $this->actingAs(User::factory()->sales()->create());

        SalesRecordService::updateCartonPrices($record, [0 => 12000]);

        $record->refresh();

        $this->assertSame(12000.0, (float) $record->products[0]['carton_price']);
        $this->assertSame('27000.00', $record->total_value);
    }

    public function test_locked_sales_records_cannot_have_carton_prices_changed(): void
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

        $this->expectException(ValidationException::class);

        SalesRecordService::updateCartonPrices($record, [0 => 12000]);
    }
}
