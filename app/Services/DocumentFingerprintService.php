<?php

namespace App\Services;

use App\Enums\DocumentKind;
use App\Models\DocumentFingerprint;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DocumentFingerprintService
{
    /**
     * @var array<int, DocumentKind>
     */
    private const RESUBMITTABLE_KINDS = [
        DocumentKind::SalesReceipt,
        DocumentKind::SalesCreditAuthorization,
        DocumentKind::TrialOrderReceipt,
        DocumentKind::OrderPaymentProof,
    ];

    /**
     * Block a changed upload when the same agent already used that exact file
     * on another record.
     *
     * @throws ValidationException
     */
    public function assertUnique(Model $model): void
    {
        foreach ($this->uploadsFor($model) as $field => $kind) {
            if (! $model->isDirty($field)) {
                continue;
            }

            $path = $model->getAttribute($field);

            if (blank($path)) {
                continue;
            }

            $metadata = $this->metadata($model, $field, (string) $path);

            if ($metadata === null) {
                continue;
            }

            $ownerId = $model->documentOwnerId($field);

            if ($ownerId === null) {
                continue;
            }

            $existing = $this->findDuplicate(
                $model,
                $field,
                $kind,
                $ownerId,
                $metadata['sha256'],
            );

            if ($existing) {
                if ($this->canReuseOpenReceipt($existing, $ownerId)) {
                    continue;
                }

                throw ValidationException::withMessages([
                    $field => $this->duplicateMessage($existing),
                ]);
            }
        }
    }

    /**
     * Persist the content fingerprint for each changed upload.
     *
     * @throws ValidationException
     */
    public function sync(Model $model): void
    {
        foreach ($this->uploadsFor($model) as $field => $kind) {
            if (! $model->wasRecentlyCreated && ! $model->wasChanged($field)) {
                continue;
            }

            $model->documentFingerprints()
                ->where('document_kind', $kind->value)
                ->delete();

            $path = $model->getAttribute($field);

            if (blank($path)) {
                continue;
            }

            $metadata = $this->metadata($model, $field, (string) $path);

            if ($metadata === null) {
                continue;
            }

            $ownerId = $model->documentOwnerId($field);

            if ($ownerId === null) {
                continue;
            }

            try {
                $fingerprint = $model->documentFingerprints()->make([
                    'document_kind' => $kind,
                    'owner_id' => $ownerId,
                    'uploaded_by' => $model->documentUploaderId($field),
                    'disk' => $model->documentDisk($field),
                    'path' => $path,
                    'original_name' => $model->documentOriginalName($field),
                    'mime_type' => $metadata['mime_type'],
                    'size' => $metadata['size'],
                    'sha256' => $metadata['sha256'],
                    'is_legacy' => false,
                ]);

                $fingerprint->allowDuplicateKey = $this->shouldAllowDuplicateKey(
                    $model,
                    $field,
                    $kind,
                    $ownerId,
                    $metadata['sha256'],
                );

                $fingerprint->save();
            } catch (QueryException $exception) {
                if (! $this->isUniqueViolation($exception)) {
                    throw $exception;
                }

                $existing = DocumentFingerprint::query()
                    ->forOwnerHash($ownerId, $metadata['sha256'])
                    ->orderBy('id')
                    ->first();

                throw ValidationException::withMessages([
                    $field => $existing
                        ? $this->duplicateMessage($existing)
                        : 'This file has already been uploaded by this agent for another record.',
                ]);
            }
        }
    }

    /**
     * @return array<string, DocumentKind>
     */
    protected function uploadsFor(Model $model): array
    {
        return method_exists($model, 'documentUploads')
            ? $model->documentUploads()
            : [];
    }

    protected function findDuplicate(
        Model $model,
        string $field,
        DocumentKind $kind,
        int $ownerId,
        string $sha256,
    ): ?DocumentFingerprint {
        $documentId = $model->getKey();

        return DocumentFingerprint::query()
            ->forOwnerHash($ownerId, $sha256)
            ->when($documentId !== null, function ($query) use ($model, $documentId, $kind): void {
                $query->where(function ($query) use ($model, $documentId, $kind): void {
                    $query->where('documentable_type', '!=', $model->getMorphClass())
                        ->orWhere('documentable_id', '!=', $documentId)
                        ->orWhere('document_kind', '!=', $kind->value);
                });
            })
            ->orderBy('id')
            ->first();
    }

    /**
     * A permitted user may re-use a receipt file while the previous record is
     * still open for review.
     */
    protected function canReuseOpenReceipt(DocumentFingerprint $existing, int $ownerId): bool
    {
        if (! in_array($existing->document_kind, self::RESUBMITTABLE_KINDS, true)) {
            return false;
        }

        if (! $this->ownerMayResubmit($ownerId)) {
            return false;
        }

        $document = $existing->documentable;

        return $document instanceof Model
            && method_exists($document, 'isOpenForReceiptResubmission')
            && $document->isOpenForReceiptResubmission();
    }

    protected function shouldAllowDuplicateKey(
        Model $model,
        string $field,
        DocumentKind $kind,
        int $ownerId,
        string $sha256,
    ): bool {
        if (! in_array($kind, self::RESUBMITTABLE_KINDS, true)) {
            return false;
        }

        if (! method_exists($model, 'isOpenForReceiptResubmission')
            || ! $model->isOpenForReceiptResubmission()) {
            return false;
        }

        if (! $this->ownerMayResubmit($ownerId)) {
            return false;
        }

        return $this->findDuplicate($model, $field, $kind, $ownerId, $sha256) !== null;
    }

    protected function ownerMayResubmit(int $ownerId): bool
    {
        return User::find($ownerId)?->canResubmitReceipts()
            || (auth()->user()?->canResubmitReceipts() ?? false);
    }

    /**
     * @return array{sha256: string, size: int|null, mime_type: string|null}|null
     */
    public function metadata(Model $model, string $field, string $path): ?array
    {
        $disk = $model->documentDisk($field);
        $storage = Storage::disk($disk);

        try {
            if (! $storage->exists($path)) {
                if (! is_file($path)) {
                    Log::warning('Uploaded document could not be fingerprinted because the file is missing.', [
                        'document' => $model::class,
                        'id' => $model->getKey(),
                        'field' => $field,
                        'disk' => $disk,
                        'path' => $path,
                    ]);

                    return null;
                }

                return [
                    'sha256' => (string) hash_file('sha256', $path),
                    'size' => is_file($path) ? filesize($path) : null,
                    'mime_type' => function_exists('mime_content_type') ? (mime_content_type($path) ?: null) : null,
                ];
            }

            $stream = $storage->readStream($path);

            if (! is_resource($stream)) {
                return null;
            }

            $context = hash_init('sha256');
            hash_update_stream($context, $stream);
            fclose($stream);

            return [
                'sha256' => hash_final($context),
                'size' => $storage->size($path),
                'mime_type' => $storage->mimeType($path) ?: null,
            ];
        } catch (\Throwable $exception) {
            Log::warning('Uploaded document could not be fingerprinted.', [
                'document' => $model::class,
                'id' => $model->getKey(),
                'field' => $field,
                'disk' => $disk,
                'path' => $path,
                'error' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    protected function duplicateMessage(DocumentFingerprint $existing): string
    {
        $date = $existing->created_at?->format('d M Y');

        return 'This file was already uploaded for '.$existing->documentLabel()
            .' as '.($existing->document_kind?->getLabel() ?? 'a document')
            .($date ? " on {$date}" : '')
            .'. Please upload a different document.';
    }

    protected function isUniqueViolation(QueryException $exception): bool
    {
        return $exception->getCode() === '23000'
            || str_contains(strtolower($exception->getMessage()), 'unique')
            || str_contains(strtolower($exception->getMessage()), 'duplicate');
    }

    public static function enforcementStartedAt(): ?CarbonInterface
    {
        $value = Setting::getValue('duplicate_upload_enforcement_started_at');

        return filled($value) ? Carbon::parse($value) : null;
    }

    public static function markEnforcementStarted(): void
    {
        if (Setting::getValue('duplicate_upload_enforcement_started_at')) {
            return;
        }

        Setting::setValue('duplicate_upload_enforcement_started_at', now()->toIso8601String());
    }
}
