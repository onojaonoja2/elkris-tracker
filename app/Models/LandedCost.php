<?php

namespace App\Models;

use App\Enums\LandedCostAllocationMethod;
use App\Enums\LandedCostStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class LandedCost extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'number',
        'supplier_id',
        'purchase_order_id',
        'shipment_id',
        'cost_date',
        'cost_type',
        'description',
        'amount',
        'currency',
        'allocation_method',
        'status',
        'journal_entry_id',
        'posted_at',
        'posted_by',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => LandedCostStatus::class,
            'allocation_method' => LandedCostAllocationMethod::class,
            'cost_date' => 'date',
            'posted_at' => 'datetime',
            'amount' => 'decimal:2',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function isDraft(): bool
    {
        return $this->status === LandedCostStatus::Draft;
    }
}
