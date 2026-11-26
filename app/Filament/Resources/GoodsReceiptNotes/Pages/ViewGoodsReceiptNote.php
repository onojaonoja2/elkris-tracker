<?php

namespace App\Filament\Resources\GoodsReceiptNotes\Pages;

use App\Filament\Resources\GoodsReceiptNotes\GoodsReceiptNoteResource;
use App\Services\FinanceDocumentExporter;
use App\Services\GoodsReceiptService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewGoodsReceiptNote extends ViewRecord
{
    protected static string $resource = GoodsReceiptNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => FinanceDocumentExporter::goodsReceiptNote($this->record)),
            Action::make('post')
                ->label('Post Receipt')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->isDraft())
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        GoodsReceiptService::post($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Receipt could not be posted')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Goods receipt posted')->send();
                }),
        ];
    }
}
