<?php

namespace App\Models;

use App\Enums\AccountType;
use App\Enums\CashFlowCategory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class Account extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'code',
        'name',
        'type',
        'parent_id',
        'is_active',
        'is_cash',
        'cash_flow_category',
        'is_system',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'type' => AccountType::class,
            'cash_flow_category' => CashFlowCategory::class,
            'is_active' => 'boolean',
            'is_cash' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function journalLines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOfType(Builder $query, AccountType $type): Builder
    {
        return $query->where('type', $type->value);
    }

    public function normalBalance(): string
    {
        return $this->type->normalBalance();
    }

    public function isDebitNormal(): bool
    {
        return $this->type->isDebitNormal();
    }

    protected static function booted(): void
    {
        static::saving(function (Account $account): void {
            if (! $account->isDirty('code') && ! $account->isDirty('type')) {
                return;
            }

            $account->code = trim((string) $account->code);

            if ($account->code === '') {
                throw ValidationException::withMessages([
                    'code' => 'An account code is required.',
                ]);
            }

            if ($account->is_system && $account->exists && ($account->isDirty('code') || $account->isDirty('type'))) {
                throw ValidationException::withMessages([
                    'code' => 'System account codes and types cannot be changed.',
                ]);
            }
        });
    }
}
