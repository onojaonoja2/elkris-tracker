<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'purchase_order_id',
        'product_type_id',
        'description',
        'grammage',
        'quantity_ordered',
        'quantity_received',
        'unit_price',
        'tax_rate',
        'tax_amount',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'quantity_ordered' => 'decimal:2',
            'quantity_received' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function goodsReceiptItems(): HasMany
    {
        return $this->hasMany(GoodsReceiptNoteItem::class);
    }

    public function remainingQuantity(): float
    {
        return max(0, round((float) $this->quantity_ordered - (float) $this->quantity_received, 2));
    }

    protected static function booted(): void
    {
        static::saving(function (PurchaseOrderItem $item): void {
            $gross = round((float) $item->quantity_ordered * (float) $item->unit_price, 2);
            $item->tax_amount = round($gross * (float) $item->tax_rate / 100, 2);
            $item->line_total = round($gross + $item->tax_amount, 2);
        });
    }
}
