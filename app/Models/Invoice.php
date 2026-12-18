<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\SupplierInvoiceMatchStatus;
use App\Models\Concerns\HasFinanceApproval;
use App\Models\Concerns\HasReviewFlags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Invoice extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasFinanceApproval, HasReviewFlags;

    protected $fillable = [
        'type',
        'number',
        'supplier_invoice_number',
        'customer_id',
        'supplier_id',
        'vendor_name',
        'sales_record_id',
        'order_id',
        'purchase_order_id',
        'goods_receipt_note_id',
        'invoice_date',
        'due_date',
        'status',
        'match_status',
        'matched_at',
        'matched_by',
        'match_notes',
        'subtotal',
        'discount_total',
        'tax_total',
        'wht_rate',
        'wht_amount',
        'total',
        'amount_paid',
        'amount_credited',
        'balance',
        'currency',
        'notes',
        'agent_number',
        'office_key',
        'office_name',
        'office_address',
        'journal_entry_id',
        'posted_at',
        'posted_by',
        'voided_at',
        'voided_by',
        'void_reason',
        'created_by',
        'flagged_by',
        'flagged_at',
        'flag_reason',
        'flag_resolved_by',
        'flag_resolved_at',
        'flag_resolution_notes',
    ];

    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'status' => InvoiceStatus::class,
            'match_status' => SupplierInvoiceMatchStatus::class,
            'invoice_date' => 'date',
            'due_date' => 'date',
            'posted_at' => 'datetime',
            'matched_at' => 'datetime',
            'voided_at' => 'datetime',
            'flagged_at' => 'datetime',
            'flag_resolved_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'tax_total' => 'decimal:2',
            'wht_rate' => 'decimal:2',
            'wht_amount' => 'decimal:2',
            'total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'amount_credited' => 'decimal:2',
            'balance' => 'decimal:2',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function salesRecord(): BelongsTo
    {
        return $this->belongsTo(SalesRecord::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function goodsReceiptNote(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptNote::class);
    }

    public function matchedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(VoucherAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function scopeSales(Builder $query): Builder
    {
        return $query->where('type', InvoiceType::Sales->value);
    }

    public function scopePurchase(Builder $query): Builder
    {
        return $query->where('type', InvoiceType::Purchase->value);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [
            InvoiceStatus::Posted->value,
            InvoiceStatus::PartiallyPaid->value,
        ]);
    }

    public function isDraft(): bool
    {
        return $this->status === InvoiceStatus::Draft;
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function outstandingBalance(): float
    {
        return max(0.0, round((float) $this->total - (float) $this->amount_paid - (float) $this->amount_credited, 2));
    }

    public function syncFinancialState(): void
    {
        if ($this->status === InvoiceStatus::Void) {
            $this->forceFill(['balance' => 0])->saveQuietly();

            return;
        }

        $this->load('lines');

        $subtotal = round((float) $this->lines->sum('line_total'), 2);
        $discountTotal = round((float) $this->lines->sum('discount'), 2);
        $taxTotal = round((float) $this->lines->sum('tax_amount'), 2);
        $total = round($subtotal + $taxTotal, 2);
        $whtRate = $this->type === InvoiceType::Purchase
            ? min(100, max(0, (float) $this->wht_rate))
            : 0.0;
        $whtAmount = round($subtotal * $whtRate / 100, 2);
        $balance = max(0.0, round($total - (float) $this->amount_paid - (float) $this->amount_credited, 2));

        $status = $this->status;

        if ($status !== InvoiceStatus::Draft && $status !== InvoiceStatus::Void) {
            $status = match (true) {
                $balance <= 0 => InvoiceStatus::Paid,
                (float) $this->amount_paid > 0 || (float) $this->amount_credited > 0 => InvoiceStatus::PartiallyPaid,
                default => InvoiceStatus::Posted,
            };
        }

        $this->forceFill([
            'subtotal' => $subtotal,
            'discount_total' => $discountTotal,
            'tax_total' => $taxTotal,
            'wht_rate' => $whtRate,
            'wht_amount' => $whtAmount,
            'total' => $total,
            'balance' => $balance,
            'status' => $status,
        ])->saveQuietly();
    }

    protected static function booted(): void
    {
        static::deleting(function (Invoice $invoice): void {
            if (! $invoice->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Posted invoices cannot be deleted. Void the invoice instead.',
                ]);
            }
        });
    }
}
