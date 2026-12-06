<?php

namespace Database\Factories;

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceListItem>
 */
class PriceListItemFactory extends Factory
{
    protected $model = PriceListItem::class;

    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'product_type_id' => ProductType::factory(),
            'grammage' => 1000,
            'unit_price' => 5000,
            'carton_price' => null,
            'effective_from' => now()->startOfDay(),
            'effective_to' => null,
            'is_active' => true,
            'notes' => null,
        ];
    }
}
