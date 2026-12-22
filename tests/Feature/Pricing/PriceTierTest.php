<?php

namespace Tests\Feature\Pricing;

use App\Enums\PriceTier;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Services\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PriceTierTest extends TestCase
{
    use RefreshDatabase;

    private ProductType $productType;

    private PriceListItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $priceList = PriceList::factory()->default()->create();

        $this->productType = ProductType::factory()->create([
            'name' => 'Tiered Oat Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 12],
            ],
        ]);

        $this->item = PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => 58000,
            'wholesale_piece_price' => 4500,
            'wholesale_carton_price' => 52000,
            'staff_piece_price' => 4000,
            'staff_carton_price' => 47000,
            'effective_from' => now()->subDay(),
        ]);
    }

    public function test_resolver_returns_prices_for_each_tier(): void
    {
        $this->assertSame(5000.0, PriceResolver::unitPrice($this->productType, 1000, null, PriceTier::Retail));
        $this->assertSame(58000.0, PriceResolver::cartonPrice($this->productType, 1000, null, PriceTier::Retail));

        $this->assertSame(4500.0, PriceResolver::unitPrice($this->productType, 1000, null, PriceTier::Wholesale));
        $this->assertSame(52000.0, PriceResolver::cartonPrice($this->productType, 1000, null, PriceTier::Wholesale));

        $this->assertSame(4000.0, PriceResolver::unitPrice($this->productType, 1000, null, PriceTier::Staff));
        $this->assertSame(47000.0, PriceResolver::cartonPrice($this->productType, 1000, null, PriceTier::Staff));
    }

    public function test_resolver_defaults_to_retail_when_called_without_a_tier(): void
    {
        $this->assertSame(5000.0, PriceResolver::unitPrice($this->productType, 1000));
        $this->assertSame(58000.0, PriceResolver::cartonPrice($this->productType, 1000));
        $this->assertSame(5000.0, PriceResolver::unitPriceForName('Tiered Oat Flour', 1000));
        $this->assertSame(58000.0, PriceResolver::cartonPriceForName('Tiered Oat Flour', 1000));
    }

    public function test_missing_tier_prices_fall_back_to_retail(): void
    {
        $this->item->update([
            'wholesale_piece_price' => null,
            'wholesale_carton_price' => null,
            'staff_piece_price' => null,
            'staff_carton_price' => null,
        ]);
        $this->item->refresh();

        $this->assertSame(5000.0, $this->item->piecePrice(PriceTier::Wholesale));
        $this->assertSame(58000.0, $this->item->cartonPrice(PriceTier::Wholesale));
        $this->assertSame(5000.0, $this->item->piecePrice(PriceTier::Staff));
        $this->assertSame(58000.0, $this->item->cartonPrice(PriceTier::Staff));
    }

    public function test_tier_piece_price_without_tier_carton_price_does_not_inherit_the_retail_carton_price(): void
    {
        $this->item->update([
            'wholesale_piece_price' => 4500,
            'wholesale_carton_price' => null,
        ]);
        $this->item->refresh();

        $this->assertSame(4500.0, $this->item->piecePrice(PriceTier::Wholesale));
        $this->assertNull($this->item->cartonPrice(PriceTier::Wholesale));
    }

    public function test_tier_carton_price_can_be_set_without_a_tier_piece_price(): void
    {
        $this->item->update([
            'staff_piece_price' => null,
            'staff_carton_price' => 47000,
        ]);
        $this->item->refresh();

        $this->assertSame(5000.0, $this->item->piecePrice(PriceTier::Staff));
        $this->assertSame(47000.0, $this->item->cartonPrice(PriceTier::Staff));
    }
}
