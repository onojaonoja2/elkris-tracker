<?php

namespace Tests\Feature\Pricing;

use App\Models\PriceList;
use App\Models\ProductType;
use Database\Seeders\ProductTypeSeeder;
use Database\Seeders\RetailPriceListSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RetailPriceListSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_default_retail_prices(): void
    {
        $this->seed(ProductTypeSeeder::class);
        $this->seed(RetailPriceListSeeder::class);

        $priceList = PriceList::where('code', 'retail')->firstOrFail();

        $this->assertTrue($priceList->is_default);
        $this->assertTrue($priceList->is_active);
        $this->assertSame(7, $priceList->items()->count());

        $this->assertDatabaseHas('price_list_items', [
            'price_list_id' => $priceList->id,
            'grammage' => 650,
            'unit_price' => 2500,
        ]);

        $this->assertDatabaseHas('price_list_items', [
            'price_list_id' => $priceList->id,
            'grammage' => 1300,
            'unit_price' => 5000,
        ]);

        $this->assertDatabaseHas('price_list_items', [
            'price_list_id' => $priceList->id,
            'grammage' => 2500,
            'unit_price' => 12500,
        ]);

        $this->assertDatabaseHas('product_types', [
            'name' => 'Oat & Fiber Flour',
        ]);

        $oatAndFibre = ProductType::where('name', 'Oat & Fiber Flour')->firstOrFail();
        $grammages = collect($oatAndFibre->availableGrammageEntries())->pluck('grammage')->all();

        $this->assertContains(1000, $grammages);
        $this->assertContains(2500, $grammages);
    }

    public function test_it_is_idempotent_and_preserves_system_carton_prices(): void
    {
        $this->seed(ProductTypeSeeder::class);
        $this->seed(RetailPriceListSeeder::class);

        $priceList = PriceList::where('code', 'retail')->firstOrFail();
        $item = $priceList->items()->where('grammage', 650)->firstOrFail();
        $item->update(['carton_price' => 61000]);

        $this->seed(RetailPriceListSeeder::class);

        $this->assertSame(7, $priceList->items()->count());
        $this->assertSame('61000.00', $item->fresh()->carton_price);
    }
}
