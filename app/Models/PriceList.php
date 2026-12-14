<?php

namespace App\Models;

use Database\Factories\PriceListFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class PriceList extends Model implements Auditable
{
    /** @use HasFactory<PriceListFactory> */
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'name',
        'code',
        'currency',
        'is_default',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PriceList $priceList): void {
            $user = auth()->user();

            if ($user) {
                if (! $priceList->exists && ! $user->hasAnyRole([
                    'admin',
                    'general_manager',
                    'manager',
                    'accountant',
                    'general_accountant',
                ])) {
                    throw ValidationException::withMessages([
                        'name' => 'You are not authorised to create price lists.',
                    ]);
                }

                if ($priceList->exists && ! $user->hasAnyRole(['admin', 'general_manager', 'manager'])) {
                    foreach (['name', 'code', 'currency', 'is_default', 'is_active', 'notes'] as $field) {
                        if ($priceList->isDirty($field)) {
                            throw ValidationException::withMessages([
                                $field => 'You are not authorised to change the price list details.',
                            ]);
                        }
                    }
                }
            }

            if (! $priceList->is_default) {
                return;
            }

            static::query()
                ->when($priceList->exists, fn ($query) => $query->whereKeyNot($priceList->getKey()))
                ->where('is_default', true)
                ->update(['is_default' => false]);
        });
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PriceListItem::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }
}
