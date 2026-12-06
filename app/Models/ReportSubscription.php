<?php

namespace App\Models;

use App\Enums\ReportFormat;
use App\Enums\ReportFrequency;
use App\Enums\ReportType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

class ReportSubscription extends Model implements Auditable
{
    use AuditableTrait, HasFactory;

    protected $fillable = [
        'user_id',
        'name',
        'report_type',
        'format',
        'frequency',
        'recipients',
        'filters',
        'is_active',
        'last_run_at',
        'next_run_at',
        'last_status',
        'last_error',
        'last_file_path',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'report_type' => ReportType::class,
            'format' => ReportFormat::class,
            'frequency' => ReportFrequency::class,
            'filters' => 'array',
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $query): void {
                $query->whereNull('next_run_at')
                    ->orWhere('next_run_at', '<=', now());
            });
    }

    public function recipientList(): array
    {
        return collect(explode(',', (string) $this->recipients))
            ->map(fn (string $email): string => trim($email))
            ->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }

    protected static function booted(): void
    {
        static::creating(function (ReportSubscription $subscription): void {
            $subscription->user_id ??= auth()->id();
            $subscription->created_by ??= auth()->id();
            $subscription->next_run_at ??= $subscription->frequency->nextRunAt();
        });
    }
}
