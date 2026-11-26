<?php

namespace App\Filament\Resources\PurchaseOrders\Pages;

use App\Filament\Resources\GoodsReceiptNotes\GoodsReceiptNoteResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Services\FinanceDocumentExporter;
use App\Services\PurchaseOrderService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewPurchaseOrder extends ViewRecord
{
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => FinanceDocumentExporter::purchaseOrder($this->record)),
            Action::make('submit')
                ->label('Submit')
                ->icon('heroicon-o-paper-airplane')
                ->color('info')
                ->visible(fn (): bool => $this->record->isDraft())
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        PurchaseOrderService::submit($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Action failed')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Purchase order submitted')->send();
                }),
            Action::make('approve')
                ->label('Approve')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->isPendingApproval()
                    && (auth()->user()?->isProcurementApprover() ?? false))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        PurchaseOrderService::approve($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Action failed')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Purchase order approved')->send();
                }),
            Action::make('reject')
                ->label('Reject')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->isPendingApproval()
                    && (auth()->user()?->isProcurementApprover() ?? false))
                ->form([Textarea::make('reason')->required()])
                ->action(function (array $data): void {
                    try {
                        PurchaseOrderService::reject($this->record, auth()->user(), $data['reason']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Action failed')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Purchase order rejected')->send();
                }),
            Action::make('receive')
                ->label('Record GRN')
                ->icon('heroicon-o-inbox-arrow-down')
                ->color('success')
                ->visible(fn (): bool => $this->record->canReceive())
                ->url(fn (): string => GoodsReceiptNoteResource::getUrl('create', [
                    'purchase_order_id' => $this->record->id,
                ])),
        ];
    }
}
