<?php

namespace App\Models;

use App\Enums\StockBatchStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceiptNoteItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'goods_receipt_note_id',
        'purchase_order_item_id',
        'product_type_id',
        'description',
        'grammage',
        'quantity_received',
        'quantity_rejected',
        'unit_cost',
        'batch_number',
        'manufacturing_date',
        'expiry_date',
        'batch_status',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'quantity_received' => 'decimal:2',
            'quantity_rejected' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'manufacturing_date' => 'date',
            'expiry_date' => 'date',
            'batch_status' => StockBatchStatus::class,
        ];
    }

    public function goodsReceiptNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptNote::class);
    }

    public function purchaseOrderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    public function landedCostAllocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class);
    }

    public function acceptedQuantity(): float
    {
        return max(0, round((float) $this->quantity_received - (float) $this->quantity_rejected, 2));
    }
}
