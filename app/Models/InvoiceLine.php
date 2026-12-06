<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    use HasFactory;

    protected $fillable = [
        'invoice_id',
        'account_id',
        'product_type_id',
        'description',
        'quantity',
        'unit_price',
        'discount',
        'tax_rate',
        'tax_amount',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function productType(): BelongsTo
    {
        return $this->belongsTo(ProductType::class);
    }

    protected static function booted(): void
    {
        static::saving(function (InvoiceLine $line): void {
            $gross = max(0, (float) $line->quantity * (float) $line->unit_price);
            $discount = min(max(0, (float) $line->discount), $gross);
            $lineTotal = round($gross - $discount, 2);
            $taxAmount = round($lineTotal * max(0, (float) $line->tax_rate) / 100, 2);

            $line->discount = $discount;
            $line->line_total = $lineTotal;
            $line->tax_amount = $taxAmount;
        });
    }
}
