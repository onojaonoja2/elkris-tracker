<?php

namespace App\Models;

use App\Enums\StatutoryRemittanceType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class StatutoryRemittance extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'type',
        'period_start',
        'period_end',
        'amount',
        'remittance_date',
        'bank_account_id',
        'journal_entry_id',
        'reference',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => StatutoryRemittanceType::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'remittance_date' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'bank_account_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
