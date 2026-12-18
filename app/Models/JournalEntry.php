<?php

namespace App\Models;

use App\Enums\JournalEntryStatus;
use App\Models\Concerns\HasFinanceApproval;
use App\Models\Concerns\HasReviewFlags;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class JournalEntry extends Model implements Auditable
{
    use AuditableTrait, HasFactory, HasFinanceApproval, HasReviewFlags;

    protected $fillable = [
        'reference',
        'entry_date',
        'description',
        'status',
        'source_type',
        'source_id',
        'reversal_of_id',
        'created_by',
        'posted_by',
        'posted_at',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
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
            'entry_date' => 'date',
            'status' => JournalEntryStatus::class,
            'posted_at' => 'datetime',
            'reversed_at' => 'datetime',
            'flagged_at' => 'datetime',
            'flag_resolved_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopePosted(Builder $query): Builder
    {
        return $query->whereIn('status', [
            JournalEntryStatus::Posted->value,
            JournalEntryStatus::Reversed->value,
        ]);
    }

    public function scopeBetween(Builder $query, mixed $from, mixed $to): Builder
    {
        return $query->whereDate('entry_date', '>=', $from)
            ->whereDate('entry_date', '<=', $to);
    }

    public function isDraft(): bool
    {
        return $this->status === JournalEntryStatus::Draft;
    }

    public function isPosted(): bool
    {
        return $this->status === JournalEntryStatus::Posted;
    }

    public function isReversed(): bool
    {
        return $this->status === JournalEntryStatus::Reversed;
    }

    public function totalDebit(): float
    {
        return round((float) $this->lines->sum('debit'), 2);
    }

    public function totalCredit(): float
    {
        return round((float) $this->lines->sum('credit'), 2);
    }

    public function isBalanced(): bool
    {
        return abs($this->totalDebit() - $this->totalCredit()) < 0.005;
    }

    protected static function booted(): void
    {
        static::updating(function (JournalEntry $entry): void {
            $originalStatus = $entry->getOriginal('status');
            $originalStatus = $originalStatus instanceof JournalEntryStatus
                ? $originalStatus->value
                : $originalStatus;

            if (! in_array($originalStatus, [
                JournalEntryStatus::Posted->value,
                JournalEntryStatus::Reversed->value,
            ], true)) {
                return;
            }

            $allowed = [
                'status',
                'reversed_by',
                'reversed_at',
                'reversal_reason',
                'flagged_by',
                'flagged_at',
                'flag_reason',
                'flag_resolved_by',
                'flag_resolved_at',
                'flag_resolution_notes',
                'updated_at',
            ];
            $dirty = array_diff(array_keys($entry->getDirty()), $allowed);

            if ($dirty !== []) {
                throw ValidationException::withMessages([
                    'status' => 'Posted journal entries cannot be edited. Reverse the entry instead.',
                ]);
            }
        });

        static::deleting(function (JournalEntry $entry): void {
            if (! $entry->isDraft()) {
                throw ValidationException::withMessages([
                    'status' => 'Posted journal entries cannot be deleted. Reverse the entry instead.',
                ]);
            }
        });
    }
}
