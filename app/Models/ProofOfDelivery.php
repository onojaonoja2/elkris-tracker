<?php

namespace App\Models;

use Database\Factories\ProofOfDeliveryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class ProofOfDelivery extends Model implements Auditable
{
    /** @use HasFactory<ProofOfDeliveryFactory> */
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'delivery_stop_id',
        'file_path',
        'original_name',
        'received_by_name',
        'notes',
        'captured_by',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
        ];
    }

    public function deliveryStop(): BelongsTo
    {
        return $this->belongsTo(DeliveryStop::class);
    }

    public function capturer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'captured_by');
    }
}
