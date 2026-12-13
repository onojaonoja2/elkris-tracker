<?php

namespace App\Filament\Resources\CreditNotes\Pages;

use App\Enums\DocumentStatus;
use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Services\FinanceDocumentExporter;
use App\Services\FinanceDocumentService;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewCreditNote extends ViewRecord
{
    protected static string $resource = CreditNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => FinanceDocumentExporter::creditNote($this->record)),
            EditAction::make()
                ->visible(fn (): bool => $this->record->status === DocumentStatus::Draft),
            Action::make('approve')
                ->label('Approve & Post')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === DocumentStatus::Draft
                    && (auth()->user()?->canApproveFinanceDocuments() ?? false))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        FinanceDocumentService::approve($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Credit note could not be approved')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Credit note approved and posted')->send();
                }),
        ];
    }
}
