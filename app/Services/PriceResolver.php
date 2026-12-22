<?php

namespace App\Services;

use App\Enums\PriceTier;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

class PriceResolver
{
    public static function defaultList(): ?PriceList
    {
        return PriceList::query()
            ->active()
            ->default()
            ->orderBy('id')
            ->first();
    }

    public static function for(
        ProductType|int $productType,
        int $grammage,
        ?CarbonInterface $date = null,
    ): ?PriceListItem {
        $list = self::defaultList();

        if (! $list || $grammage <= 0) {
            return null;
        }

        $productTypeId = $productType instanceof ProductType ? $productType->getKey() : $productType;

        return PriceListItem::query()
            ->where('price_list_id', $list->getKey())
            ->where('product_type_id', $productTypeId)
            ->where('grammage', $grammage)
            ->active()
            ->effectiveOn($date ?? Carbon::now())
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();
    }

    public static function forName(
        ?string $productName,
        int $grammage,
        ?CarbonInterface $date = null,
    ): ?PriceListItem {
        if (blank($productName) || $grammage <= 0) {
            return null;
        }

        $productType = ProductType::query()->where('name', $productName)->first();

        if (! $productType) {
            return null;
        }

        return self::for($productType, $grammage, $date);
    }

    public static function unitPrice(
        ProductType|int $productType,
        int $grammage,
        ?CarbonInterface $date = null,
        PriceTier $tier = PriceTier::Retail,
    ): ?float {
        $item = self::for($productType, $grammage, $date);

        return $item?->piecePrice($tier);
    }

    public static function unitPriceForName(
        ?string $productName,
        int $grammage,
        ?CarbonInterface $date = null,
        PriceTier $tier = PriceTier::Retail,
    ): ?float {
        $item = self::forName($productName, $grammage, $date);

        return $item?->piecePrice($tier);
    }

    public static function cartonPrice(
        ProductType|int $productType,
        int $grammage,
        ?CarbonInterface $date = null,
        PriceTier $tier = PriceTier::Retail,
    ): ?float {
        $item = self::for($productType, $grammage, $date);

        return $item?->cartonPrice($tier);
    }

    public static function cartonPriceForName(
        ?string $productName,
        int $grammage,
        ?CarbonInterface $date = null,
        PriceTier $tier = PriceTier::Retail,
    ): ?float {
        $item = self::forName($productName, $grammage, $date);

        return $item?->cartonPrice($tier);
    }
}
