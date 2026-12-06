<?php

namespace App\Models;

use App\Enums\StockAdjustmentStatus;
use App\Enums\StockAdjustmentType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class StockAdjustment extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'reference',
        'adjustment_date',
        'warehouse_id',
        'type',
        'status',
        'reason',
        'notes',
        'requested_by',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'journal_entry_id',
    ];

    protected function casts(): array
    {
        return [
            'adjustment_date' => 'date',
            'type' => StockAdjustmentType::class,
            'status' => StockAdjustmentStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockAdjustmentItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function totalCost(): float
    {
        return (float) $this->items->sum(
            fn (StockAdjustmentItem $item): float => (float) $item->quantity * (float) $item->unit_cost,
        );
    }

    public function isPending(): bool
    {
        return $this->status === StockAdjustmentStatus::Pending;
    }
}
