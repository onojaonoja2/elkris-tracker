<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Services\FinanceDocumentExporter;
use App\Services\FinanceDocumentService;
use App\Services\InvoiceService;
use App\Support\InvoicePaymentActions;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => FinanceDocumentExporter::invoice($this->record)),
            InvoicePaymentActions::forInvoice(),
            EditAction::make()
                ->visible(fn (): bool => InvoiceResource::canEdit($this->record)),
            Action::make('approve')
                ->label('Post')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->isDraft()
                    && (auth()->user()?->isFinanceViewer() ?? false))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        FinanceDocumentService::approve($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Invoice could not be posted')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Invoice posted')->send();
                }),
            Action::make('void')
                ->label('Void Invoice')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->journal_entry_id !== null
                    && $this->record->status !== InvoiceStatus::Void
                    && (auth()->user()?->hasAnyRole(['admin', 'manager', 'general_manager']) ?? false))
                ->form([
                    Textarea::make('reason')->label('Void Reason')->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        InvoiceService::void($this->record, auth()->user(), $data['reason']);
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Invoice could not be voided')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Invoice voided')->send();
                }),
        ];
    }
}
