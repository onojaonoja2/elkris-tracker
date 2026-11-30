<?php

namespace App\Console\Commands;

use App\Enums\DocumentKind;
use App\Models\CreditCollection;
use App\Models\DocumentFingerprint;
use App\Models\Order;
use App\Models\SalesRecord;
use App\Models\TrialOrder;
use App\Models\User;
use App\Services\DocumentFingerprintService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;

class AuditDocumentUploads extends Command
{
    protected $signature = 'documents:audit
        {--commit : Persist fingerprints for existing uploads}
        {--allow-existing-conflicts : Mark legacy duplicate files as approved}
        {--actor= : Admin email or ID approving legacy conflicts}
        {--report= : CSV report path}';

    protected $description = 'Fingerprint existing proof uploads and report files that were reused by the same agent.';

    /**
     * @var array<int, array<string, string>>
     */
    private array $reportRows = [];

    /**
     * @var array<string, array{owner_id: int, label: string, path: string, kind: string}>
     */
    private array $seen = [];

    public function handle(DocumentFingerprintService $fingerprints): int
    {
        $commit = (bool) $this->option('commit');
        $allowExisting = (bool) $this->option('allow-existing-conflicts');
        $actor = null;

        if ($commit) {
            $actor = $this->resolveActor();

            if (! $actor) {
                $this->error('An admin actor is required to commit fingerprints. Use --actor=email or create an admin user.');

                return self::FAILURE;
            }
        }

        $targets = [
            Order::class => [
                'payment_proof_path' => DocumentKind::OrderPaymentProof,
            ],
            SalesRecord::class => [
                'receipt_path' => DocumentKind::SalesReceipt,
                'payment_proof_path' => DocumentKind::SalesPaymentProof,
                'credit_authorization_path' => DocumentKind::SalesCreditAuthorization,
            ],
            TrialOrder::class => [
                'receipt_path' => DocumentKind::TrialOrderReceipt,
            ],
            CreditCollection::class => [
                'payment_proof_path' => DocumentKind::CreditCollectionProof,
            ],
        ];

        $scanned = 0;
        $missing = 0;
        $duplicates = 0;
        $created = 0;

        foreach ($targets as $modelClass => $fields) {
            $this->info('Scanning '.class_basename($modelClass).'...');

            $modelClass::query()
                ->when($modelClass === CreditCollection::class, fn ($query) => $query->with('salesRecord'))
                ->chunkById(250, function ($records) use (
                    $fields,
                    $fingerprints,
                    $commit,
                    $allowExisting,
                    $actor,
                    &$scanned,
                    &$missing,
                    &$duplicates,
                    &$created,
                ): void {
                    foreach ($records as $record) {
                        if (! $record instanceof Model) {
                            continue;
                        }

                        foreach ($fields as $field => $kind) {
                            $path = $record->getAttribute($field);

                            if (blank($path)) {
                                continue;
                            }

                            $scanned++;

                            $metadata = $fingerprints->metadata($record, $field, (string) $path);

                            if ($metadata === null) {
                                $missing++;

                                $this->reportRows[] = [
                                    'status' => 'missing',
                                    'owner_id' => (string) ($record->documentOwnerId($field) ?? ''),
                                    'document_type' => $record::class,
                                    'document_id' => (string) $record->getKey(),
                                    'document' => $this->documentLabel($record),
                                    'document_kind' => $kind->value,
                                    'path' => (string) $path,
                                    'sha256' => '',
                                    'duplicate_of' => '',
                                ];

                                continue;
                            }

                            $ownerId = $record->documentOwnerId($field);

                            if ($ownerId === null) {
                                $missing++;

                                continue;
                            }

                            $key = $ownerId.':'.$metadata['sha256'];
                            $duplicateOf = $this->seen[$key] ?? null;

                            if ($duplicateOf) {
                                $duplicates++;
                            } else {
                                $this->seen[$key] = [
                                    'owner_id' => $ownerId,
                                    'label' => $this->documentLabel($record),
                                    'path' => (string) $path,
                                    'kind' => $kind->value,
                                ];
                            }

                            $this->reportRows[] = [
                                'status' => $duplicateOf ? 'duplicate' : 'unique',
                                'owner_id' => (string) $ownerId,
                                'document_type' => $record::class,
                                'document_id' => (string) $record->getKey(),
                                'document' => $this->documentLabel($record),
                                'document_kind' => $kind->value,
                                'path' => (string) $path,
                                'sha256' => $metadata['sha256'],
                                'duplicate_of' => $duplicateOf['label'] ?? '',
                            ];

                            if (! $commit) {
                                continue;
                            }

                            $alreadyExists = DocumentFingerprint::query()
                                ->where('documentable_type', $record->getMorphClass())
                                ->where('documentable_id', $record->getKey())
                                ->where('document_kind', $kind->value)
                                ->where('path', (string) $path)
                                ->exists();

                            if ($alreadyExists) {
                                continue;
                            }

                            DocumentFingerprint::query()->create([
                                'documentable_type' => $record->getMorphClass(),
                                'documentable_id' => $record->getKey(),
                                'document_kind' => $kind,
                                'owner_id' => $ownerId,
                                'uploaded_by' => $record->documentUploaderId($field),
                                'disk' => $record->documentDisk($field),
                                'path' => (string) $path,
                                'original_name' => $record->documentOriginalName($field),
                                'mime_type' => $metadata['mime_type'],
                                'size' => $metadata['size'],
                                'sha256' => $metadata['sha256'],
                                'is_legacy' => true,
                                'legacy_approved_by' => $allowExisting ? $actor?->id : null,
                                'legacy_approved_at' => $allowExisting ? now() : null,
                            ]);

                            $created++;
                        }
                    }
                });
        }

        $reportPath = $this->writeReport();

        $this->newLine();
        $this->table(
            ['Uploads scanned', 'Missing files', 'Reused files', 'Fingerprints created'],
            [[$scanned, $missing, $duplicates, $created]],
        );

        $this->info('Report written to: '.$reportPath);

        if (! $commit) {
            $this->warn('Dry run only. Re-run with --commit to persist fingerprints.');

            return self::SUCCESS;
        }

        DocumentFingerprintService::markEnforcementStarted();

        if ($duplicates > 0 && ! $allowExisting) {
            $this->warn('Legacy conflicts were saved as pending. Approve them on the Upload Audit screen or re-run with --allow-existing-conflicts.');
        }

        $this->info('Duplicate upload enforcement is active. New uploads are checked against all fingerprints.');

        return self::SUCCESS;
    }

    private function resolveActor(): ?User
    {
        $actor = $this->option('actor');

        if (filled($actor)) {
            return User::query()
                ->where(function ($query) use ($actor): void {
                    $query->where('email', $actor)->orWhere('id', $actor);
                })
                ->where('role', 'admin')
                ->first();
        }

        return User::query()->where('role', 'admin')->orderBy('id')->first();
    }

    private function documentLabel(Model $record): string
    {
        if ($record instanceof Order) {
            return 'Order #'.$record->id;
        }

        if ($record instanceof SalesRecord) {
            return 'Sales Record #SR-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT);
        }

        if ($record instanceof TrialOrder) {
            return 'Trial Order #'.$record->id;
        }

        if ($record instanceof CreditCollection) {
            return 'Collection for Sales Record #SR-'.str_pad((string) $record->sales_record_id, 6, '0', STR_PAD_LEFT);
        }

        return class_basename($record).' #'.$record->getKey();
    }

    private function writeReport(): string
    {
        $path = $this->option('report');

        if (blank($path)) {
            $path = storage_path('app/document-duplicate-report-'.now()->format('Ymd-His').'.csv');
        } elseif (! str_starts_with($path, DIRECTORY_SEPARATOR) && ! preg_match('/^[A-Za-z]:[\\\\\/]/', $path)) {
            $path = storage_path('app/'.$path);
        }

        File::ensureDirectoryExists(dirname($path));

        $handle = fopen($path, 'w');

        if ($handle === false) {
            throw new \RuntimeException('Unable to open report file: '.$path);
        }

        fputcsv($handle, [
            'status',
            'owner_id',
            'document_type',
            'document_id',
            'document',
            'document_kind',
            'path',
            'sha256',
            'duplicate_of',
        ]);

        foreach ($this->reportRows as $row) {
            fputcsv($handle, [
                $row['status'],
                $row['owner_id'],
                $row['document_type'],
                $row['document_id'],
                $row['document'],
                $row['document_kind'],
                $row['path'],
                $row['sha256'],
                $row['duplicate_of'],
            ]);
        }

        fclose($handle);

        return $path;
    }
}
