<?php

namespace App\Support;

use App\Models\ProductType;
use App\Services\PriceResolver;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ProductPriceForm
{
    public static function applyUnitPrice(
        Set $set,
        Get $get,
        string $productNameKey = 'product_name',
        string $grammageKey = 'grammage',
        string $priceKey = 'price',
    ): void {
        $productName = $get($productNameKey);
        $grammage = (int) ($get($grammageKey) ?? 0);
        $price = PriceResolver::unitPriceForName($productName, $grammage);

        if ($price !== null) {
            $set($priceKey, $price);
        }
    }

    public static function applyUnitPriceForProductType(
        Set $set,
        Get $get,
        string $productTypeKey = 'product_type_id',
        string $grammageKey = 'grammage',
        string $priceKey = 'price',
    ): void {
        $productType = ProductType::find($get($productTypeKey));
        $grammage = (int) ($get($grammageKey) ?? 0);

        if (! $productType) {
            return;
        }

        $price = PriceResolver::unitPrice($productType, $grammage);

        if ($price !== null) {
            $set($priceKey, $price);
        }
    }

    public static function applySystemCartonPrice(
        Set $set,
        Get $get,
        string $productNameKey = 'product_name',
        string $grammageKey = 'grammage',
        string $cartonPriceKey = 'carton_price',
    ): void {
        $productName = $get($productNameKey);
        $grammage = (int) ($get($grammageKey) ?? 0);
        $cartonPrice = PriceResolver::cartonPriceForName($productName, $grammage);

        $set($cartonPriceKey, $cartonPrice);
    }
}
