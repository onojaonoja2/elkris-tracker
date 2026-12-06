<?php

namespace App\Models;

use App\Enums\PurchaseRequisitionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class PurchaseRequisition extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'number',
        'request_date',
        'required_date',
        'department',
        'requested_by',
        'status',
        'total_estimated',
        'currency',
        'notes',
        'approved_by',
        'approved_at',
        'rejection_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => PurchaseRequisitionStatus::class,
            'request_date' => 'date',
            'required_date' => 'date',
            'approved_at' => 'datetime',
            'total_estimated' => 'decimal:2',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequisitionItem::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function isDraft(): bool
    {
        return $this->status === PurchaseRequisitionStatus::Draft;
    }

    public function isSubmitted(): bool
    {
        return $this->status === PurchaseRequisitionStatus::Submitted;
    }

    public function isApproved(): bool
    {
        return $this->status === PurchaseRequisitionStatus::Approved;
    }
}
