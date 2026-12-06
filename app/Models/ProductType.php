<?php

namespace App\Models;

use App\Enums\ProductTypeVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class ProductType extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = ['name', 'available_grammages', 'is_active'];

    protected function casts(): array
    {
        return [
            'available_grammages' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ProductType $productType): void {
            $productType->available_grammages = array_map(
                fn (mixed $entry): array => static::normalizeGrammageEntry($entry),
                $productType->available_grammages ?? [],
            );
        });
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'product_type_id');
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function priceListItems(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<int, array{grammage: int, carton_quantity: int, display_unit: string, packaging: string, visibility: string}>
     */
    public function availableGrammageEntries(): array
    {
        return array_map(
            fn (mixed $entry): array => static::normalizeGrammageEntry($entry),
            $this->available_grammages ?? [],
        );
    }

    /**
     * @return array<int, array{grammage: int, carton_quantity: int, display_unit: string, packaging: string, visibility: string}>
     */
    public function visibleGrammageEntries(ProductTypeVisibility $audience): array
    {
        return array_values(array_filter(
            $this->availableGrammageEntries(),
            fn (array $entry): bool => $this->entryIsVisibleTo($entry, $audience),
        ));
    }

    public function hasVisibleGrammages(ProductTypeVisibility $audience): bool
    {
        return $this->visibleGrammageEntries($audience) !== [];
    }

    public function isGrammageVisibleTo(ProductTypeVisibility $audience, int $grammage): bool
    {
        foreach ($this->availableGrammageEntries() as $entry) {
            if ($entry['grammage'] === $grammage) {
                return $this->entryIsVisibleTo($entry, $audience);
            }
        }

        return false;
    }

    /**
     * @return array{grammage: int, carton_quantity: int, display_unit: string, packaging: string, visibility: string}|null
     */
    public function grammageEntryFor(int $grammage): ?array
    {
        foreach ($this->availableGrammageEntries() as $entry) {
            if ($entry['grammage'] === $grammage) {
                return $entry;
            }
        }

        return null;
    }

    public function cartonQuantityFor(int $grammage): int
    {
        return $this->grammageEntryFor($grammage)['carton_quantity'] ?? 1;
    }

    /**
     * Get the packaging type for a weight: 'carton' or 'bag'.
     */
    public function packagingFor(int $grammage): string
    {
        return $this->grammageEntryFor($grammage)['packaging'] ?? 'carton';
    }

    /**
     * Format a grammage according to the entry's display unit preference.
     * Weights at or above 1000g can be shown in kg; everything else stays in
     * grams. Falls back to a plain gram display when no entry exists.
     */
    public static function formatGrammage(?ProductType $productType, int $grammage): string
    {
        return static::formatGrammageEntry($productType?->grammageEntryFor($grammage), $grammage);
    }

    /**
     * @param  array{grammage?: int, display_unit?: string}|null  $entry
     */
    public static function formatGrammageEntry(?array $entry, ?int $grammage = null): string
    {
        $grammage = $grammage ?? (int) ($entry['grammage'] ?? 0);

        if ($entry && ($entry['display_unit'] ?? 'g') === 'kg' && $grammage >= 1000) {
            $value = $grammage / 1000;

            return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'kg';
        }

        return $grammage.'g';
    }

    /**
     * Get the singular packaging label for a weight ('Carton' or 'Bag').
     */
    public static function packagingLabel(?ProductType $productType, int $grammage): string
    {
        return ($productType?->packagingFor($grammage) ?? 'carton') === 'bag' ? 'Bag' : 'Carton';
    }

    /**
     * @return array{grammage: int, carton_quantity: int, display_unit: string, packaging: string, visibility: string}
     */
    public static function normalizeGrammageEntry(mixed $entry): array
    {
        if (is_array($entry)) {
            $visibility = ProductTypeVisibility::tryFrom((string) ($entry['visibility'] ?? ProductTypeVisibility::All->value))
                ?? ProductTypeVisibility::All;

            return [
                'grammage' => (int) ($entry['grammage'] ?? $entry['weight'] ?? 0),
                'carton_quantity' => (int) ($entry['carton_quantity'] ?? 1),
                'display_unit' => (string) ($entry['display_unit'] ?? 'g'),
                'packaging' => (string) ($entry['packaging'] ?? 'carton'),
                'visibility' => $visibility->value,
            ];
        }

        return [
            'grammage' => (int) $entry,
            'carton_quantity' => 1,
            'display_unit' => 'g',
            'packaging' => 'carton',
            'visibility' => ProductTypeVisibility::All->value,
        ];
    }

    /**
     * @param  array{visibility: string}  $entry
     */
    private function entryIsVisibleTo(array $entry, ProductTypeVisibility $audience): bool
    {
        $visibility = ProductTypeVisibility::tryFrom($entry['visibility']) ?? ProductTypeVisibility::All;

        return match ($audience) {
            ProductTypeVisibility::Agents => $visibility->isVisibleToAgents(),
            ProductTypeVisibility::Warehouses => $visibility->isVisibleToWarehouses(),
            ProductTypeVisibility::All => true,
        };
    }
}
