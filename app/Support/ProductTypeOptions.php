<?php

namespace App\Support;

use App\Enums\ProductTypeVisibility;
use App\Models\ProductType;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class ProductTypeOptions
{
    /**
     * Active product types that have at least one weight agents may select.
     *
     * @return array<int|string, string>
     */
    public static function forAgents(): array
    {
        return static::agentProductTypes()->pluck('name', 'id')->all();
    }

    /**
     * Active product types that have at least one weight agents may select.
     *
     * @return array<string, string>
     */
    public static function forAgentsByName(): array
    {
        return static::agentProductTypes()->pluck('name', 'name')->all();
    }

    /**
     * All active product types. Warehouses may stock agent-only products, so
     * warehouse stock screens intentionally show everything.
     *
     * @return array<int|string, string>
     */
    public static function forWarehouses(): array
    {
        return ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, string>
     */
    public static function forWarehousesByName(): array
    {
        return ProductType::query()->active()->orderBy('name')->pluck('name', 'name')->all();
    }

    /**
     * @return array<string, string>
     */
    public static function grammagesForAgents(ProductType|int|string|null $product): array
    {
        $productType = static::resolveProductType($product);

        if (! $productType) {
            return [];
        }

        return collect($productType->visibleGrammageEntries(ProductTypeVisibility::Agents))
            ->mapWithKeys(fn (array $entry): array => [
                (string) $entry['grammage'] => ProductType::formatGrammageEntry($entry),
            ])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    public static function grammagesForWarehouses(ProductType|int|string|null $product): array
    {
        $productType = static::resolveProductType($product);

        if (! $productType) {
            return [];
        }

        return collect($productType->availableGrammageEntries())
            ->mapWithKeys(fn (array $entry): array => [
                (string) $entry['grammage'] => ProductType::formatGrammageEntry($entry),
            ])
            ->all();
    }

    public static function resolveProductType(ProductType|int|string|null $product): ?ProductType
    {
        if ($product instanceof ProductType) {
            return $product;
        }

        if ($product === null || $product === '') {
            return null;
        }

        if (is_int($product)) {
            return ProductType::find($product);
        }

        return ProductType::where('id', $product)->first()
            ?? ProductType::where('name', $product)->first();
    }

    /**
     * @param  array<int, array{product_type_id?: int|string|null, product_name?: string|null, grammage?: int|string|null}>  $lines
     */
    public static function assertAgentVisibleLines(array $lines): void
    {
        $invalid = [];

        foreach ($lines as $line) {
            $productType = static::resolveProductType(
                $line['product_type_id'] ?? $line['product_name'] ?? null
            );

            if (! $productType) {
                continue;
            }

            $grammage = (int) ($line['grammage'] ?? 0);

            if ($productType->is_active && $productType->isGrammageVisibleTo(ProductTypeVisibility::Agents, $grammage)) {
                continue;
            }

            $invalid[] = $productType->name.' ('.ProductType::formatGrammage($productType, $grammage).')';
        }

        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'items' => 'The following products are not available to agents: '.implode(', ', $invalid).'.',
            ]);
        }
    }

    /**
     * @return Collection<int, ProductType>
     */
    private static function agentProductTypes(): Collection
    {
        return ProductType::query()
            ->active()
            ->orderBy('name')
            ->get()
            ->filter(fn (ProductType $productType): bool => $productType->hasVisibleGrammages(ProductTypeVisibility::Agents));
    }
}
