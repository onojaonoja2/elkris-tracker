<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class JournalLine extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'journal_entry_id',
        'account_id',
        'description',
        'debit',
        'credit',
        'party_type',
        'party_id',
    ];

    protected function casts(): array
    {
        return [
            'debit' => 'decimal:2',
            'credit' => 'decimal:2',
        ];
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function party(): MorphTo
    {
        return $this->morphTo();
    }

    public function signedAmount(): float
    {
        return round((float) $this->debit - (float) $this->credit, 2);
    }

    protected static function booted(): void
    {
        $guard = function (JournalLine $line): void {
            if ($line->journalEntry && ! $line->journalEntry->isDraft()) {
                throw ValidationException::withMessages([
                    'journal_entry_id' => 'Lines on posted journal entries are locked.',
                ]);
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }
}
