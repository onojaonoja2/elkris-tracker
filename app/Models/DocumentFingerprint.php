<?php

namespace App\Models;

use App\Enums\DocumentKind;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentFingerprint extends Model
{
    use HasFactory;

    /**
     * Allows a permitted resubmission to bypass the unique duplicate key.
     */
    public bool $allowDuplicateKey = false;

    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'document_kind',
        'owner_id',
        'uploaded_by',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'sha256',
        'is_legacy',
        'duplicate_key',
        'legacy_approved_by',
        'legacy_approved_at',
    ];

    protected function casts(): array
    {
        return [
            'document_kind' => DocumentKind::class,
            'is_legacy' => 'boolean',
            'size' => 'integer',
            'legacy_approved_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (DocumentFingerprint $fingerprint): void {
            if ($fingerprint->is_legacy || $fingerprint->allowDuplicateKey) {
                $fingerprint->duplicate_key = null;

                return;
            }

            if (blank($fingerprint->duplicate_key) && $fingerprint->owner_id && $fingerprint->sha256) {
                $fingerprint->duplicate_key = $fingerprint->owner_id.':'.$fingerprint->sha256;
            }
        });
    }

    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function legacyApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'legacy_approved_by');
    }

    public function scopeLegacy(Builder $query): Builder
    {
        return $query->where('is_legacy', true);
    }

    public function scopePendingLegacyApproval(Builder $query): Builder
    {
        return $query->where('is_legacy', true)->whereNull('legacy_approved_at');
    }

    public function scopeForOwnerHash(Builder $query, int $ownerId, string $hash): Builder
    {
        return $query->where('owner_id', $ownerId)->where('sha256', $hash);
    }

    public function documentLabel(): string
    {
        $document = $this->documentable;

        if ($document instanceof Order) {
            return 'Order #'.$document->id;
        }

        if ($document instanceof SalesRecord) {
            return 'Sales Record #SR-'.str_pad((string) $document->id, 6, '0', STR_PAD_LEFT);
        }

        if ($document instanceof TrialOrder) {
            return 'Trial Order #'.$document->id;
        }

        if ($document instanceof CreditCollection) {
            return 'Collection for Sales Record #SR-'.str_pad((string) $document->sales_record_id, 6, '0', STR_PAD_LEFT);
        }

        return class_basename($this->documentable_type).' #'.$this->documentable_id;
    }

    public function shortHash(): string
    {
        return substr($this->sha256, 0, 12);
    }
}
