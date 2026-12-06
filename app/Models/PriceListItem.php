<?php

namespace App\Models;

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

            if (! $item->exists) {
                if ($item->unit_price !== null && ! $user->canSetUnitPrice()) {
                    throw ValidationException::withMessages([
                        'unit_price' => 'You are not authorised to set unit prices.',
                    ]);
                }

                if ($item->carton_price !== null && ! $user->canSetSystemCartonPrice()) {
                    throw ValidationException::withMessages([
                        'carton_price' => 'You are not authorised to set system-wide carton prices.',
                    ]);
                }

                return;
            }

            if ($item->isDirty('unit_price') && ! $user->canSetUnitPrice()) {
                throw ValidationException::withMessages([
                    'unit_price' => 'You are not authorised to change unit prices.',
                ]);
            }

            if ($item->isDirty('carton_price') && ! $user->canSetSystemCartonPrice()) {
                throw ValidationException::withMessages([
                    'carton_price' => 'You are not authorised to change system-wide carton prices.',
                ]);
            }
        });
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
