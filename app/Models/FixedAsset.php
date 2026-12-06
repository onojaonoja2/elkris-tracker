<?php

namespace App\Models;

use App\Enums\DepreciationMethod;
use App\Enums\FixedAssetStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class FixedAsset extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'category',
        'acquisition_date',
        'cost',
        'residual_value',
        'useful_life_months',
        'depreciation_method',
        'depreciation_rate',
        'accumulated_depreciation',
        'acquisition_journal_entry_id',
        'status',
        'location',
        'serial_number',
        'custodian_id',
        'disposal_date',
        'disposal_proceeds',
        'disposal_gain_loss',
        'disposal_journal_entry_id',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'acquisition_date' => 'date',
            'disposal_date' => 'date',
            'cost' => 'decimal:2',
            'residual_value' => 'decimal:2',
            'useful_life_months' => 'integer',
            'depreciation_method' => DepreciationMethod::class,
            'depreciation_rate' => 'decimal:4',
            'accumulated_depreciation' => 'decimal:2',
            'disposal_proceeds' => 'decimal:2',
            'disposal_gain_loss' => 'decimal:2',
            'status' => FixedAssetStatus::class,
        ];
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(AssetDepreciation::class);
    }

    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function acquisitionJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'acquisition_journal_entry_id');
    }

    public function disposalJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'disposal_journal_entry_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', FixedAssetStatus::Active->value);
    }

    public function netBookValue(): float
    {
        return round((float) $this->cost - (float) $this->accumulated_depreciation, 2);
    }

    public function monthlyDepreciation(): float
    {
        if ($this->status !== FixedAssetStatus::Active) {
            return 0.0;
        }

        $depreciable = max(0, (float) $this->cost - (float) $this->residual_value - (float) $this->accumulated_depreciation);

        if ($depreciable <= 0) {
            return 0.0;
        }

        if ($this->depreciation_method === DepreciationMethod::ReducingBalance) {
            $rate = max(0, (float) ($this->depreciation_rate ?? 0));

            return min($depreciable, round($this->netBookValue() * $rate / 100 / 12, 2));
        }

        $months = max(1, (int) $this->useful_life_months);

        return min($depreciable, round(((float) $this->cost - (float) $this->residual_value) / $months, 2));
    }
}
