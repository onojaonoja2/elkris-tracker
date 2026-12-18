<?php

namespace App\Support;

use App\Enums\PriceTier;
use App\Models\ProductType;
use App\Services\PriceResolver;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class ProductPriceForm
{
    public static function resolveTier(PriceTier|string|null $tier = null, ?Get $get = null, string $key = 'price_tier'): PriceTier
    {
        if ($tier instanceof PriceTier) {
            return $tier;
        }

        if (is_string($tier) && $tier !== '') {
            return PriceTier::tryFrom($tier) ?? PriceTier::Retail;
        }

        $state = $get ? $get($key) : null;

        if ($state instanceof PriceTier) {
            return $state;
        }

        if (is_string($state) && $state !== '') {
            return PriceTier::tryFrom($state) ?? PriceTier::Retail;
        }

        return PriceTier::Retail;
    }

    public static function applyUnitPrice(
        Set $set,
        Get $get,
        string $productNameKey = 'product_name',
        string $grammageKey = 'grammage',
        string $priceKey = 'price',
        PriceTier|string|null $tier = null,
    ): void {
        $productName = $get($productNameKey);
        $grammage = (int) ($get($grammageKey) ?? 0);
        $price = PriceResolver::unitPriceForName($productName, $grammage, null, self::resolveTier($tier, $get));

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
        PriceTier|string|null $tier = null,
    ): void {
        $productType = ProductType::find($get($productTypeKey));
        $grammage = (int) ($get($grammageKey) ?? 0);

        if (! $productType) {
            return;
        }

        $price = PriceResolver::unitPrice($productType, $grammage, null, self::resolveTier($tier, $get));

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
        PriceTier|string|null $tier = null,
    ): void {
        $productName = $get($productNameKey);
        $grammage = (int) ($get($grammageKey) ?? 0);
        $cartonPrice = PriceResolver::cartonPriceForName($productName, $grammage, null, self::resolveTier($tier, $get));

        $set($cartonPriceKey, $cartonPrice);
    }

    public static function applyUnitPriceFromCartonPriceIfMissing(
        Set $set,
        Get $get,
        string $priceKey = 'price',
        string $cartonPriceKey = 'carton_price',
        string $cartonQuantityKey = 'carton_quantity',
    ): void {
        $price = $get($priceKey);

        if (filled($price) && (float) $price > 0) {
            return;
        }

        $cartonPrice = $get($cartonPriceKey);

        if (blank($cartonPrice) || (float) $cartonPrice <= 0) {
            return;
        }

        $cartonQuantity = (int) ($get($cartonQuantityKey) ?? 0);
        $derived = ProductLinePricing::unitPriceFromCartonPrice((float) $cartonPrice, $cartonQuantity);

        if ($derived !== null) {
            $set($priceKey, $derived);
        }
    }

    public static function applyPricesForProductType(
        Set $set,
        Get $get,
        string $productTypeKey = 'product_type_id',
        string $grammageKey = 'grammage',
        string $priceKey = 'price',
        string $cartonPriceKey = 'carton_price',
        PriceTier|string|null $tier = null,
    ): void {
        $resolvedTier = self::resolveTier($tier, $get);
        $productType = ProductType::find($get($productTypeKey));
        $grammage = (int) ($get($grammageKey) ?? 0);

        if (! $productType) {
            return;
        }

        $piecePrice = PriceResolver::unitPrice($productType, $grammage, null, $resolvedTier);

        if ($piecePrice !== null) {
            $set($priceKey, $piecePrice);
        }

        $set($cartonPriceKey, PriceResolver::cartonPrice($productType, $grammage, null, $resolvedTier));
    }
}
