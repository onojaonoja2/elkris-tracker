<?php

namespace App\Models;

use App\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Shipment extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'number',
        'purchase_order_id',
        'supplier_id',
        'status',
        'shipment_date',
        'etd',
        'eta',
        'arrival_date',
        'clearance_date',
        'received_date',
        'bl_number',
        'container_number',
        'vessel_name',
        'port_of_loading',
        'port_of_discharge',
        'freight_cost',
        'clearing_cost',
        'other_cost',
        'currency',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => ShipmentStatus::class,
            'shipment_date' => 'date',
            'etd' => 'date',
            'eta' => 'date',
            'arrival_date' => 'date',
            'clearance_date' => 'date',
            'received_date' => 'date',
            'freight_cost' => 'decimal:2',
            'clearing_cost' => 'decimal:2',
            'other_cost' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function landedCosts(): HasMany
    {
        return $this->hasMany(LandedCost::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function totalImportCost(): float
    {
        return round((float) $this->freight_cost + (float) $this->clearing_cost + (float) $this->other_cost, 2);
    }
}
