<?php

namespace Tests\Feature\Pricing;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Services\PriceResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PriceResolverTest extends TestCase
{
    use RefreshDatabase;

    private PriceList $priceList;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->priceList = PriceList::factory()->default()->create();

        $this->productType = ProductType::factory()->create([
            'name' => 'Test Oat Flour',
            'available_grammages' => [
                ['grammage' => 1000, 'carton_quantity' => 12],
            ],
        ]);
    }

    public function test_it_resolves_the_unit_price_from_the_default_list(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'effective_from' => now()->subDay(),
        ]);

        $this->assertSame(5000.0, PriceResolver::unitPrice($this->productType, 1000));
    }

    public function test_it_uses_the_latest_effective_price_for_the_requested_date(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 4000,
            'effective_from' => '2026-01-01',
        ]);

        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'effective_from' => '2026-06-01',
        ]);

        $this->assertSame(4000.0, PriceResolver::unitPrice($this->productType, 1000, Carbon::parse('2026-03-01')));
        $this->assertSame(5000.0, PriceResolver::unitPrice($this->productType, 1000, Carbon::parse('2026-07-01')));
    }

    public function test_it_respects_an_end_date_on_a_price(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 4000,
            'effective_from' => '2026-01-01',
            'effective_to' => '2026-05-31',
        ]);

        $this->assertSame(4000.0, PriceResolver::unitPrice($this->productType, 1000, Carbon::parse('2026-05-15')));
        $this->assertNull(PriceResolver::unitPrice($this->productType, 1000, Carbon::parse('2026-06-01')));
    }

    public function test_it_ignores_inactive_items_and_lists(): void
    {
        $item = PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'effective_from' => now()->subDay(),
        ]);

        $item->update(['is_active' => false]);

        $this->assertNull(PriceResolver::unitPrice($this->productType, 1000));

        $item->update(['is_active' => true]);
        $this->priceList->update(['is_active' => false]);

        $this->assertNull(PriceResolver::unitPrice($this->productType, 1000));
    }

    public function test_it_ignores_a_non_default_list(): void
    {
        $otherList = PriceList::factory()->create(['is_default' => false]);

        PriceListItem::factory()->create([
            'price_list_id' => $otherList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 9999,
            'effective_from' => now()->subDay(),
        ]);

        $this->assertNull(PriceResolver::unitPrice($this->productType, 1000));
    }

    public function test_it_returns_the_carton_price_when_configured(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => 59000,
            'effective_from' => now()->subDay(),
        ]);

        $this->assertSame(59000.0, PriceResolver::cartonPrice($this->productType, 1000));
    }

    public function test_it_resolves_by_product_name(): void
    {
        PriceListItem::factory()->create([
            'price_list_id' => $this->priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 1000,
            'unit_price' => 5000,
            'effective_from' => now()->subDay(),
        ]);

        $this->assertSame(5000.0, PriceResolver::unitPriceForName('Test Oat Flour', 1000));
        $this->assertNull(PriceResolver::unitPriceForName('Unknown Product', 1000));
    }

    public function test_it_returns_null_when_no_price_exists(): void
    {
        $this->assertNull(PriceResolver::unitPrice($this->productType, 1000));
    }
}
