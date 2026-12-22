<?php

namespace App\Models;

use App\Enums\PriceTier;
use Carbon\CarbonInterface;
use Database\Factories\PriceListItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class PriceListItem extends Model implements Auditable
{
    /** @use HasFactory<PriceListItemFactory> */
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'price_list_id',
        'product_type_id',
        'grammage',
        'unit_price',
        'carton_price',
        'wholesale_piece_price',
        'wholesale_carton_price',
        'staff_piece_price',
        'staff_carton_price',
        'effective_from',
        'effective_to',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'unit_price' => 'decimal:2',
            'carton_price' => 'decimal:2',
            'wholesale_piece_price' => 'decimal:2',
            'wholesale_carton_price' => 'decimal:2',
            'staff_piece_price' => 'decimal:2',
            'staff_carton_price' => 'decimal:2',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PriceListItem $item): void {
            $user = auth()->user();

            if (! $user) {
                return;
            }

            $pieceColumns = ['unit_price', 'wholesale_piece_price', 'staff_piece_price'];
            $cartonColumns = ['carton_price', 'wholesale_carton_price', 'staff_carton_price'];
            $creating = ! $item->exists;

            foreach ($pieceColumns as $column) {
                $hasValue = $creating
                    ? $item->getAttribute($column) !== null
                    : $item->isDirty($column);

                if ($hasValue && ! $user->canSetUnitPrice()) {
                    throw ValidationException::withMessages([
                        $column => $creating
                            ? 'You are not authorised to set unit prices.'
                            : 'You are not authorised to change unit prices.',
                    ]);
                }
            }

            foreach ($cartonColumns as $column) {
                $hasValue = $creating
                    ? $item->getAttribute($column) !== null
                    : $item->isDirty($column);

                if ($hasValue && ! $user->canSetSystemCartonPrice()) {
                    throw ValidationException::withMessages([
                        $column => $creating
                            ? 'You are not authorised to set system-wide carton prices.'
                            : 'You are not authorised to change system-wide carton prices.',
                    ]);
                }
            }
        });
    }

    public function piecePrice(PriceTier $tier = PriceTier::Retail): ?float
    {
        $retail = $this->unit_price !== null ? (float) $this->unit_price : null;

        if ($tier === PriceTier::Retail) {
            return $retail;
        }

        $value = $this->getAttribute($tier->pieceColumn());

        return $value !== null ? (float) $value : $retail;
    }

    public function cartonPrice(PriceTier $tier = PriceTier::Retail): ?float
    {
        if ($tier === PriceTier::Retail) {
            return $this->carton_price !== null ? (float) $this->carton_price : null;
        }

        $carton = $this->getAttribute($tier->cartonColumn());

        if ($carton !== null) {
            return (float) $carton;
        }

        $tierPiece = $this->getAttribute($tier->pieceColumn());

        if ($tierPiece !== null) {
            return null;
        }

        return $this->carton_price !== null ? (float) $this->carton_price : null;
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /**
     * @return BelongsTo<ProductType, $this>
     */
    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeEffectiveOn(Builder $query, CarbonInterface $date): Builder
    {
        return $query
            ->whereDate('effective_from', '<=', $date)
            ->where(function (Builder $query) use ($date): void {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $date);
            });
    }
}
