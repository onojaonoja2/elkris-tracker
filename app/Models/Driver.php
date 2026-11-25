<?php

namespace App\Models;

use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Driver extends Model implements Auditable
{
    /** @use HasFactory<DriverFactory> */
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'phone',
        'license_number',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deliveryRuns(): HasMany
    {
        return $this->hasMany(DeliveryRun::class);
    }
}
