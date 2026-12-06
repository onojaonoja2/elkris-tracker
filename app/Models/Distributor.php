<?php

namespace App\Models;

use Database\Factories\DistributorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Distributor extends Model
{
    /** @use HasFactory<DistributorFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'contact_person',
        'phone',
        'email',
        'address',
        'state_id',
        'lga_id',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function lga(): BelongsTo
    {
        return $this->belongsTo(Lga::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function merchandisers(): HasMany
    {
        return $this->hasMany(User::class, 'distributor_id');
    }

    public function inventories(): HasMany
    {
        return $this->hasMany(DistributorInventory::class);
    }

    public function stockCounts(): HasMany
    {
        return $this->hasMany(StockCount::class);
    }

    public function damagedReturns(): HasMany
    {
        return $this->hasMany(DamagedStockReturn::class);
    }

    public function salesRecords(): HasMany
    {
        return $this->hasMany(SalesRecord::class);
    }

    public function hasApprovedInventory(): bool
    {
        return $this->inventories()->where('quantity', '>', 0)->exists();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @return array<int, string>
     */
    public static function activeOptions(?int $stateId = null): array
    {
        return static::query()
            ->active()
            ->when($stateId, fn (Builder $query) => $query->where(function (Builder $query) use ($stateId): void {
                $query->where('state_id', $stateId)->orWhereNull('state_id');
            }))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
