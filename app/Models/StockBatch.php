<?php

namespace App\Models;

use App\Enums\StockBatchStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class StockBatch extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'warehouse_id',
        'product_type_id',
        'grammage',
        'batch_number',
        'manufacturing_date',
        'expiry_date',
        'quantity_received',
        'quantity_remaining',
        'unit_cost',
        'status',
        'supplier_id',
        'goods_receipt_note_item_id',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'manufacturing_date' => 'date',
            'expiry_date' => 'date',
            'quantity_received' => 'decimal:2',
            'quantity_remaining' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'status' => StockBatchStatus::class,
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function goodsReceiptItem(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptNoteItem::class, 'goods_receipt_note_item_id');
    }

    public function landedCostAllocations(): HasMany
    {
        return $this->hasMany(LandedCostAllocation::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockBatchMovement::class);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', StockBatchStatus::Available->value)
            ->where('quantity_remaining', '>', 0)
            ->where(function (Builder $query): void {
                $query->whereNull('expiry_date')
                    ->orWhereDate('expiry_date', '>=', today());
            });
    }

    public function scopeFifo(Builder $query): Builder
    {
        return $query->orderBy('manufacturing_date')->orderBy('expiry_date')->orderBy('id');
    }
}
