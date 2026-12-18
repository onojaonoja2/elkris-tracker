<?php

namespace App\Models;

use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\Concerns\HasFinanceApproval;
use App\Models\Concerns\HasReviewFlags;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class PaymentVoucher extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasFinanceApproval, HasReviewFlags;

    protected $fillable = [
        'type',
        'number',
        'voucher_date',
        'party_type',
        'party_id',
        'party_name',
        'amount',
        'wht_rate',
        'wht_base',
        'wht_amount',
        'payment_method',
        'reference',
        'bank_account_id',
        'status',
        'journal_entry_id',
        'credit_collection_id',
        'notes',
        'posted_at',
        'posted_by',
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
            'type' => VoucherType::class,
            'status' => VoucherStatus::class,
            'voucher_date' => 'date',
            'posted_at' => 'datetime',
            'amount' => 'decimal:2',
            'wht_rate' => 'decimal:2',
            'wht_base' => 'decimal:2',
            'wht_amount' => 'decimal:2',
            'flagged_at' => 'datetime',
            'flag_resolved_at' => 'datetime',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bank_account_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(VoucherAllocation::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creditCollection(): BelongsTo
    {
        return $this->belongsTo(CreditCollection::class);
    }

    public function party(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function allocatedAmount(): float
    {
        return round((float) $this->allocations()->sum('amount'), 2);
    }

    public function isDraft(): bool
    {
        return $this->status === VoucherStatus::Draft;
    }
}
