<?php

namespace App\Models;

use App\Enums\DeliveryStopStatus;
use Database\Factories\DeliveryStopFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class DeliveryStop extends Model implements Auditable
{
    /** @use HasFactory<DeliveryStopFactory> */
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'delivery_run_id',
        'sequence',
        'deliverable_type',
        'deliverable_id',
        'status',
        'recipient_name',
        'delivered_at',
        'failure_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'status' => DeliveryStopStatus::class,
            'delivered_at' => 'datetime',
        ];
    }

    public function deliveryRun(): BelongsTo
    {
        return $this->belongsTo(DeliveryRun::class);
    }

    public function deliverable(): MorphTo
    {
        return $this->morphTo();
    }

    public function proofOfDelivery(): HasOne
    {
        return $this->hasOne(ProofOfDelivery::class);
    }

    public function isPending(): bool
    {
        return $this->status === DeliveryStopStatus::Pending;
    }

    public function isDelivered(): bool
    {
        return $this->status === DeliveryStopStatus::Delivered;
    }
}
