<?php

namespace App\Models;

use App\Enums\BankStatementLineStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class BankStatementLine extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'bank_account_id',
        'statement_date',
        'description',
        'reference',
        'type',
        'amount',
        'status',
        'matched_journal_line_id',
        'matched_at',
        'matched_by',
        'imported_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'statement_date' => 'date',
            'matched_at' => 'datetime',
            'status' => BankStatementLineStatus::class,
            'amount' => 'decimal:2',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bank_account_id');
    }

    public function matchedJournalLine(): BelongsTo
    {
        return $this->belongsTo(JournalLine::class, 'matched_journal_line_id');
    }

    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function importer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    public function scopeUnmatched(Builder $query): Builder
    {
        return $query->where('status', BankStatementLineStatus::Unmatched->value);
    }

    public function isDeposit(): bool
    {
        return $this->type === 'credit';
    }

    public function signedAmount(): float
    {
        return $this->isDeposit() ? (float) $this->amount : -(float) $this->amount;
    }
}
