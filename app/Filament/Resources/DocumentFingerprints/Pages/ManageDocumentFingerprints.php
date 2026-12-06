<?php

namespace App\Filament\Resources\DocumentFingerprints\Pages;

use App\Filament\Resources\DocumentFingerprints\DocumentFingerprintResource;
use App\Models\DocumentFingerprint;
use App\Services\DocumentFingerprintService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageDocumentFingerprints extends ManageRecords
{
    protected static string $resource = DocumentFingerprintResource::class;

    public static function canAccess(array $parameters = []): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public function getTitle(): string
    {
        return 'Upload Audit';
    }

    public function getSubheading(): ?string
    {
        $startedAt = DocumentFingerprintService::enforcementStartedAt();

        return $startedAt
            ? 'Duplicate upload checks apply to uploads from '.$startedAt->format('d M Y H:i').'.'
            : 'Run php artisan documents:audit to fingerprint existing uploads and set the enforcement start date.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('allowAllLegacy')
                ->label('Allow all pending legacy uploads')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Allow all pending legacy uploads')
                ->modalDescription('Pre-existing duplicate uploads will remain and be marked as approved. New uploads will still be checked against them.')
                ->visible(fn (): bool => DocumentFingerprint::query()->pendingLegacyApproval()->exists())
                ->action(function (): void {
                    $count = DocumentFingerprint::query()
                        ->pendingLegacyApproval()
                        ->update([
                            'legacy_approved_by' => auth()->id(),
                            'legacy_approved_at' => now(),
                        ]);

                    Notification::make()
                        ->title("{$count} legacy upload(s) allowed")
                        ->success()
                        ->send();
                }),
        ];
    }
}
