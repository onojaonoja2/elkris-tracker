<?php

namespace App\Models;

use App\Enums\DeliveryRunStatus;
use Database\Factories\DeliveryRunFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class DeliveryRun extends Model implements Auditable
{
    /** @use HasFactory<DeliveryRunFactory> */
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'run_date',
        'driver_id',
        'vehicle_id',
        'delivery_route_id',
        'provider_name',
        'status',
        'notes',
        'created_by',
        'dispatched_at',
        'completed_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'run_date' => 'date',
            'status' => DeliveryRunStatus::class,
            'dispatched_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function deliveryRoute(): BelongsTo
    {
        return $this->belongsTo(DeliveryRoute::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function stops(): HasMany
    {
        return $this->hasMany(DeliveryStop::class);
    }

    public function isPlanned(): bool
    {
        return $this->status === DeliveryRunStatus::Planned;
    }

    public function isDispatched(): bool
    {
        return $this->status === DeliveryRunStatus::Dispatched;
    }

    public function isCompleted(): bool
    {
        return $this->status === DeliveryRunStatus::Completed;
    }

    public function isCancelled(): bool
    {
        return $this->status === DeliveryRunStatus::Cancelled;
    }

    public function canBeEdited(): bool
    {
        return in_array($this->status, [DeliveryRunStatus::Planned, DeliveryRunStatus::Dispatched], true);
    }
}
