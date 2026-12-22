<?php

namespace App\Support;

use App\Enums\PriceTier;
use App\Models\ProductType;
use App\Services\PriceResolver;

class ProductLinePricing
{
    public static function quantityFromCartons(int $cartons, int $pieces, int $cartonQuantity): int
    {
        $cartonQuantity = max(1, $cartonQuantity);

        return max(0, ($cartons * $cartonQuantity) + $pieces);
    }

    public static function lineTotalFromCartons(
        int $cartons,
        int $pieces,
        int $cartonQuantity,
        float $unitPrice,
        ?float $cartonPrice = null,
    ): float {
        $cartonQuantity = max(1, $cartonQuantity);
        $effectiveCartonPrice = $cartonPrice ?? ($unitPrice * $cartonQuantity);

        return ($cartons * $effectiveCartonPrice) + ($pieces * $unitPrice);
    }

    public static function unitPriceFromCartonPrice(?float $cartonPrice, int $cartonQuantity): ?float
    {
        if ($cartonPrice === null || $cartonPrice <= 0) {
            return null;
        }

        return round($cartonPrice / max(1, $cartonQuantity), 2);
    }

    public static function resolveUnitPrice(?float $unitPrice, ?float $cartonPrice, int $cartonQuantity): ?float
    {
        if ($unitPrice !== null && $unitPrice > 0) {
            return $unitPrice;
        }

        return self::unitPriceFromCartonPrice($cartonPrice, $cartonQuantity);
    }

    public static function lineTotalFromQuantity(
        int $quantity,
        float $unitPrice,
        ?float $cartonPrice,
        int $cartonQuantity,
    ): float {
        if ($cartonPrice === null || $cartonQuantity <= 1) {
            return $quantity * $unitPrice;
        }

        $fullCartons = intdiv(max(0, $quantity), $cartonQuantity);
        $loosePieces = max(0, $quantity) % $cartonQuantity;

        return ($fullCartons * $cartonPrice) + ($loosePieces * $unitPrice);
    }

    /**
     * @param  array<string, mixed>  $line
     */
    public static function lineTotal(array $line, ?ProductType $productType = null): float
    {
        $productName = $line['product_name'] ?? null;
        $grammage = (int) ($line['grammage'] ?? 0);
        $unitPrice = (float) ($line['price'] ?? $line['unit_price'] ?? 0);
        $quantity = (int) ($line['quantity'] ?? 0);

        $productType ??= $productName ? ProductType::query()->where('name', $productName)->first() : null;

        $cartonQuantity = (int) ($line['carton_quantity'] ?? 0);
        $cartonQuantity = $cartonQuantity > 0
            ? $cartonQuantity
            : ($productType?->cartonQuantityFor($grammage) ?? 1);

        if ($productType && $cartonQuantity <= 1) {
            $cartonQuantity = max(1, $productType->cartonQuantityFor($grammage));
        }

        $tier = PriceTier::resolve($line['price_tier'] ?? null);

        $cartonPrice = array_key_exists('carton_price', $line) && $line['carton_price'] !== null && $line['carton_price'] !== ''
            ? (float) $line['carton_price']
            : ($productType ? PriceResolver::cartonPrice($productType, $grammage, null, $tier) : null);

        $cartons = (int) ($line['cartons'] ?? 0);
        $pieces = (int) ($line['pieces'] ?? 0);

        if ($quantity > 0) {
            return self::lineTotalFromQuantity($quantity, $unitPrice, $cartonPrice, $cartonQuantity);
        }

        if (($cartons + $pieces) > 0) {
            return self::lineTotalFromCartons(
                $cartons,
                $pieces,
                $cartonQuantity,
                $unitPrice,
                $cartonPrice,
            );
        }

        return 0.0;
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function total(array $lines): float
    {
        $total = 0.0;

        foreach ($lines as $line) {
            $total += self::lineTotal($line);
        }

        return $total;
    }
}
