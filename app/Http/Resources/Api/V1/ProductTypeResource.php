<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\PriceTier;
use App\Enums\ProductTypeVisibility;
use App\Models\ProductType;
use App\Services\PriceResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

class ProductTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $audience = $this->audienceFor($request);
        $date = Carbon::now();

        $variants = collect($this->visibleGrammageEntries($audience))
            ->map(fn (array $entry): array => [
                'grammage' => $entry['grammage'],
                'grammage_label' => ProductType::formatGrammageEntry($entry),
                'carton_quantity' => $entry['carton_quantity'],
                'packaging' => $entry['packaging'],
                'packaging_label' => ProductType::packagingLabel($this->resource, $entry['grammage']),
                'unit_price' => PriceResolver::unitPrice($this->resource, $entry['grammage'], $date),
                'carton_price' => PriceResolver::cartonPrice($this->resource, $entry['grammage'], $date),
                'retail_piece_price' => PriceResolver::unitPrice($this->resource, $entry['grammage'], $date, PriceTier::Retail),
                'retail_carton_price' => PriceResolver::cartonPrice($this->resource, $entry['grammage'], $date, PriceTier::Retail),
                'wholesale_piece_price' => PriceResolver::unitPrice($this->resource, $entry['grammage'], $date, PriceTier::Wholesale),
                'wholesale_carton_price' => PriceResolver::cartonPrice($this->resource, $entry['grammage'], $date, PriceTier::Wholesale),
                'staff_piece_price' => PriceResolver::unitPrice($this->resource, $entry['grammage'], $date, PriceTier::Staff),
                'staff_carton_price' => PriceResolver::cartonPrice($this->resource, $entry['grammage'], $date, PriceTier::Staff),
            ])
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_active' => (bool) $this->is_active,
            'variants' => $variants,
        ];
    }

    private function audienceFor(Request $request): ProductTypeVisibility
    {
        $fieldRoles = [
            'community_sales_representative',
            'open_market',
            'retail_market',
            'field_agent',
            'sales',
            'rep',
            'lead',
        ];

        return $request->user()?->hasAnyRole($fieldRoles)
            ? ProductTypeVisibility::Agents
            : ProductTypeVisibility::All;
    }
}
