<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LandedCostAllocation extends Model
{
    use HasFactory;

    protected $fillable = [
        'landed_cost_id',
        'goods_receipt_note_item_id',
        'purchase_order_item_id',
        'basis_amount',
        'allocated_amount',
    ];

    protected function casts(): array
    {
        return [
            'basis_amount' => 'decimal:2',
            'allocated_amount' => 'decimal:2',
        ];
    }

    public function landedCost(): BelongsTo
    {
        return $this->belongsTo(LandedCost::class);
    }

    public function goodsReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptNoteItem::class, 'goods_receipt_note_item_id');
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }
}
