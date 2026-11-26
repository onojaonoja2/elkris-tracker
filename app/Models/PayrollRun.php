<?php

namespace App\Models;

use App\Enums\PayrollRunStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class PayrollRun extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'reference',
        'period_start',
        'period_end',
        'pay_date',
        'status',
        'gross_total',
        'paye_total',
        'pension_employee_total',
        'pension_employer_total',
        'nhf_total',
        'nsitf_total',
        'itf_total',
        'other_deductions_total',
        'net_total',
        'journal_entry_id',
        'payment_journal_entry_id',
        'approved_by',
        'approved_at',
        'paid_by',
        'paid_at',
        'created_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'pay_date' => 'date',
            'status' => PayrollRunStatus::class,
            'gross_total' => 'decimal:2',
            'paye_total' => 'decimal:2',
            'pension_employee_total' => 'decimal:2',
            'pension_employer_total' => 'decimal:2',
            'nhf_total' => 'decimal:2',
            'nsitf_total' => 'decimal:2',
            'itf_total' => 'decimal:2',
            'other_deductions_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(PayrollItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function paymentJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'payment_journal_entry_id');
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollRunStatus::Draft;
    }

    public function isCalculated(): bool
    {
        return $this->status === PayrollRunStatus::Calculated;
    }

    public function isApproved(): bool
    {
        return $this->status === PayrollRunStatus::Approved;
    }

    public function isPaid(): bool
    {
        return $this->status === PayrollRunStatus::Paid;
    }
}
