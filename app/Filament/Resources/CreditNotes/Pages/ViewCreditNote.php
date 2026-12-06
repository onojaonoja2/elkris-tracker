<?php

namespace App\Filament\Resources\CreditNotes\Pages;

use App\Enums\DocumentStatus;
use App\Filament\Resources\CreditNotes\CreditNoteResource;
use App\Services\CreditNoteService;
use App\Services\FinanceDocumentExporter;
use Filament\Actions\Action;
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
            Action::make('post')
                ->label('Post Credit Note')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === DocumentStatus::Draft)
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        CreditNoteService::post($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Credit note could not be posted')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Credit note posted')->send();
                }),
        ];
    }
}
