<?php

namespace App\Models;

use App\Enums\SalesTargetPeriod;
use App\Enums\SalesTargetScope;
use App\Enums\SalesTargetStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTarget extends Model
{
    use HasFactory;

    protected $fillable = [
        'scope_type',
        'sales_region_id',
        'state_id',
        'user_id',
        'period_type',
        'period_start',
        'period_end',
        'target_amount',
        'target_units',
        'status',
        'is_master_target',
        'created_by',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'supersedes_target_id',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'scope_type' => SalesTargetScope::class,
            'period_type' => SalesTargetPeriod::class,
            'status' => SalesTargetStatus::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'approved_at' => 'datetime',
            'target_amount' => 'decimal:2',
            'target_units' => 'decimal:2',
            'is_master_target' => 'boolean',
        ];
    }

    public function salesRegion(): BelongsTo
    {
        return $this->belongsTo(SalesRegion::class);
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_target_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', SalesTargetStatus::Active->value);
    }

    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('status', SalesTargetStatus::PendingApproval->value);
    }

    public function scopeForPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query->whereDate('period_start', '<=', $to)
            ->whereDate('period_end', '>=', $from);
    }

    public function scopeForScope(Builder $query, SalesTargetScope $scope, ?int $salesRegionId = null, ?int $stateId = null, ?int $userId = null): Builder
    {
        return $query
            ->where('scope_type', $scope->value)
            ->when($salesRegionId !== null, fn (Builder $query) => $query->where('sales_region_id', $salesRegionId))
            ->when($stateId !== null, fn (Builder $query) => $query->where('state_id', $stateId))
            ->when($userId !== null, fn (Builder $query) => $query->where('user_id', $userId));
    }
}
