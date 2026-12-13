<?php

namespace App\Filament\Resources\JournalEntries\Pages;

use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Services\AccountingService;
use App\Services\FinanceDocumentService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewJournalEntry extends ViewRecord
{
    protected static string $resource = JournalEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make()
                ->visible(fn (): bool => $this->record->isDraft()),
            Action::make('approve')
                ->label('Approve & Post')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->isDraft()
                    && (auth()->user()?->canApproveFinanceDocuments() ?? false))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        FinanceDocumentService::approve($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Journal could not be approved')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Journal entry approved and posted')->send();
                }),
            Action::make('reverse')
                ->label('Reverse Entry')
                ->icon('heroicon-o-arrow-uturn-left')
                ->color('danger')
                ->visible(fn (): bool => $this->record->isPosted()
                    && (auth()->user()?->hasAnyRole(['admin', 'manager', 'general_manager']) ?? false))
                ->form([
                    Textarea::make('reason')->label('Reversal Reason')->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        AccountingService::reverse($this->record, auth()->user(), $data['reason']);
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Journal could not be reversed')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Reversal entry posted')->send();
                }),
        ];
    }
}
