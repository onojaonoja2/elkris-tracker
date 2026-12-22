<?php

namespace App\Models;

use App\Support\ProductLinePricing;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Product extends Model implements Auditable
{
    use AuditableTrait;

    protected $fillable = [
        'order_id',
        'product_type_id',
        'product_name',
        'grammage',
        'quantity',
        'cartons',
        'pieces',
        'carton_quantity',
        'price',
        'carton_price',
        'price_tier',
        'promotion_type',
        'free_quantity',
    ];

    protected function casts(): array
    {
        return [
            'grammage' => 'integer',
            'quantity' => 'integer',
            'cartons' => 'integer',
            'pieces' => 'integer',
            'carton_quantity' => 'integer',
            'price' => 'decimal:2',
            'carton_price' => 'decimal:2',
            'free_quantity' => 'integer',
        ];
    }

    /**
     * Get the order that owns this product entry.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            if (! $product->product_type_id && $product->product_name) {
                $product->product_type_id = ProductType::where('name', $product->product_name)->value('id');
            }

            if ($product->carton_quantity === null && $product->product_type_id && $product->grammage) {
                $product->carton_quantity = ProductType::find($product->product_type_id)
                    ?->cartonQuantityFor((int) $product->grammage) ?? 1;
            }

            if (($product->cartons !== null || $product->pieces !== null) && ((int) ($product->cartons ?? 0) + (int) ($product->pieces ?? 0)) > 0 && $product->carton_quantity) {
                $product->quantity = ProductLinePricing::quantityFromCartons(
                    (int) $product->cartons,
                    (int) $product->pieces,
                    (int) $product->carton_quantity,
                );
            }
        });
    }
}
