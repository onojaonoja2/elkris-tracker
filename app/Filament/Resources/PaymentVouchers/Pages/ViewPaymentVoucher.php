<?php

namespace App\Filament\Resources\PaymentVouchers\Pages;

use App\Enums\VoucherStatus;
use App\Filament\Resources\PaymentVouchers\PaymentVoucherResource;
use App\Services\FinanceDocumentExporter;
use App\Services\PaymentVoucherService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewPaymentVoucher extends ViewRecord
{
    protected static string $resource = PaymentVoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Download PDF')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => FinanceDocumentExporter::voucher($this->record)),
            Action::make('post')
                ->label('Post Voucher')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === VoucherStatus::Draft)
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        PaymentVoucherService::post($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Voucher could not be posted')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Voucher posted')->send();
                }),
        ];
    }
}
