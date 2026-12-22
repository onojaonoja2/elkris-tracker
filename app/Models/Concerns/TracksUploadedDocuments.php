<?php

namespace App\Models\Concerns;

use App\Enums\DocumentKind;
use App\Models\DocumentFingerprint;
use App\Services\DocumentFingerprintService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Tracks financial/proof uploads by content hash so the same file cannot be
 * reused by the same agent on another record.
 */
trait TracksUploadedDocuments
{
    public static function bootTracksUploadedDocuments(): void
    {
        static::saving(function (Model $model): void {
            app(DocumentFingerprintService::class)->assertUnique($model);
        });

        static::saved(function (Model $model): void {
            app(DocumentFingerprintService::class)->sync($model);
        });

        static::deleted(function (Model $model): void {
            $model->documentFingerprints()->delete();
        });
    }

    public function documentFingerprints(): MorphMany
    {
        return $this->morphMany(DocumentFingerprint::class, 'documentable');
    }

    /**
     * @return array<string, DocumentKind>
     */
    public function documentUploads(): array
    {
        return [];
    }

    public function documentOwnerId(string $field): ?int
    {
        return auth()->id();
    }

    public function documentUploaderId(string $field): ?int
    {
        return auth()->id();
    }

    /**
     * Whether a repeated receipt upload is allowed while this record is still
     * waiting for finance review.
     */
    public function isOpenForReceiptResubmission(): bool
    {
        return false;
    }

    public function documentDisk(string $field): string
    {
        return 's3';
    }

    public function documentOriginalName(string $field): ?string
    {
        if ($field === 'credit_authorization_path' && filled($this->credit_authorization_original_name ?? null)) {
            return $this->credit_authorization_original_name;
        }

        $path = $this->getAttribute($field);

        return filled($path) ? basename((string) $path) : null;
    }
}
