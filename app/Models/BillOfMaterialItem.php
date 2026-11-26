<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BillOfMaterialItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'bill_of_material_id',
        'raw_material_id',
        'quantity',
        'wastage_percent',
        'unit_cost',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'wastage_percent' => 'decimal:2',
            'unit_cost' => 'decimal:4',
        ];
    }

    public function billOfMaterial(): BelongsTo
    {
        return $this->belongsTo(BillOfMaterial::class);
    }

    public function rawMaterial(): BelongsTo
    {
        return $this->belongsTo(RawMaterial::class);
    }

    public function extendedQuantity(): float
    {
        return round((float) $this->quantity * (1 + ((float) $this->wastage_percent / 100)), 4);
    }

    protected static function booted(): void
    {
        static::saving(function (BillOfMaterialItem $item): void {
            if ((float) $item->unit_cost <= 0 && $item->raw_material_id) {
                $item->unit_cost = (float) (RawMaterial::query()->whereKey($item->raw_material_id)->value('unit_cost') ?? 0);
            }
        });
    }
}
