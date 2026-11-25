<?php

namespace Tests\Feature\Pricing;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Support\ProductLinePricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductLinePricingTest extends TestCase
{
    use RefreshDatabase;

    private ProductType $productType;

    private PriceList $priceList;

    protected function setUp(): void
    {
        parent::setUp();

        $this->priceList = PriceList::factory()->default()->create();

        $this->productType = ProductType::factory()->create([
            'name' => 'Pricing Test Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 20],
            ],
        ]);
    }

    public function test_it_prices_pieces_without_a_carton_price(): void
    {
        $total = ProductLinePricing::lineTotal($this->line(quantity: 43, price: 1000));

        $this->assertSame(43000.0, $total);
    }

    public function test_it_applies_a_transaction_carton_price_to_full_cartons(): void
    {
        $total = ProductLinePricing::lineTotal($this->line(
            quantity: 43,
            price: 1000,
            cartonQuantity: 20,
            cartonPrice: 12000,
        ));

        $this->assertSame(27000.0, $total);
    }

    public function test_it_falls_back_to_the_system_carton_price(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 1000,
            'carton_price' => 12000,
            'effective_from' => now()->subDay(),
        ]);

        $total = ProductLinePricing::lineTotal($this->line(quantity: 43, price: 1000));

        $this->assertSame(27000.0, $total);
    }

    public function test_a_transaction_carton_price_takes_precedence_over_the_system_default(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 1000,
            'carton_price' => 12000,
            'effective_from' => now()->subDay(),
        ]);

        $total = ProductLinePricing::lineTotal($this->line(
            quantity: 43,
            price: 1000,
            cartonQuantity: 20,
            cartonPrice: 13000,
        ));

        $this->assertSame(29000.0, $total);
    }

    public function test_it_uses_explicit_cartons_and_pieces_when_quantity_is_absent(): void
    {
        $total = ProductLinePricing::lineTotal($this->line(
            quantity: 0,
            price: 1000,
            cartons: 2,
            pieces: 3,
            cartonQuantity: 20,
            cartonPrice: 12000,
        ));

        $this->assertSame(27000.0, $total);
    }

    public function test_it_corrects_a_missing_carton_quantity_from_the_product_type(): void
    {
        $total = ProductLinePricing::lineTotal($this->line(
            quantity: 43,
            price: 1000,
            cartonQuantity: 1,
            cartonPrice: 12000,
        ));

        $this->assertSame(27000.0, $total);
    }

    public function test_it_returns_zero_for_an_empty_line(): void
    {
        $this->assertSame(0.0, ProductLinePricing::lineTotal([]));
    }

    /**
     * @return array<string, mixed>
     */
    private function line(
        int $quantity,
        float $price,
        int $cartons = 0,
        int $pieces = 0,
        int $cartonQuantity = 0,
        ?float $cartonPrice = null,
    ): array {
        return [
            'product_name' => $this->productType->name,
            'grammage' => 1000,
            'quantity' => $quantity,
            'cartons' => $cartons,
            'pieces' => $pieces,
            'carton_quantity' => $cartonQuantity,
            'price' => $price,
            'carton_price' => $cartonPrice,
        ];
    }
}
