<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseRequisitionItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_requisition_id',
        'product_type_id',
        'description',
        'grammage',
        'quantity',
        'estimated_unit_price',
        'line_total',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'quantity' => 'decimal:2',
            'estimated_unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function requisition(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequisition::class, 'purchase_requisition_id');
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    protected static function booted(): void
    {
        static::saving(function (PurchaseRequisitionItem $item): void {
            $item->line_total = round((float) $item->quantity * (float) $item->estimated_unit_price, 2);
        });
    }
}
