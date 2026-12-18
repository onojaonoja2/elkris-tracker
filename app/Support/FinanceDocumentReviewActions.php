<?php

namespace App\Support;

use App\Enums\JournalEntryStatus;
use App\Enums\VoucherStatus;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Services\FinanceDocumentReviewService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class FinanceDocumentReviewActions
{
    public static function flag(string $name = 'flag'): Action
    {
        return Action::make($name)
            ->label('Flag')
            ->icon('heroicon-o-flag')
            ->color('warning')
            ->visible(fn (PaymentVoucher|JournalEntry $record): bool => (auth()->user()?->isFinanceViewer() ?? false)
                && ! $record->isFlagged()
                && ! ($record instanceof PaymentVoucher && $record->status === VoucherStatus::Cancelled)
                && ! ($record instanceof JournalEntry && $record->status === JournalEntryStatus::Reversed))
            ->form([
                Textarea::make('flag_reason')
                    ->label('Flag Reason')
                    ->required()
                    ->rows(3),
            ])
            ->action(function (PaymentVoucher|JournalEntry $record, array $data): void {
                try {
                    FinanceDocumentReviewService::flag($record, auth()->user(), $data['flag_reason']);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Document could not be flagged')
                        ->body(collect($exception->errors())->flatten()->implode(' '))
                        ->send();

                    return;
                }

                Notification::make()->warning()->title('Document flagged for review')->send();
            });
    }

    public static function resolve(string $name = 'resolveFlag'): Action
    {
        return Action::make($name)
            ->label('Resolve Flag')
            ->icon('heroicon-o-check-badge')
            ->color('success')
            ->visible(fn (PaymentVoucher|JournalEntry $record): bool => $record->isFlagged()
                && (auth()->user()?->isFinanceViewer() ?? false))
            ->form([
                Textarea::make('flag_resolution_notes')
                    ->label('Resolution Notes')
                    ->rows(3),
            ])
            ->action(function (PaymentVoucher|JournalEntry $record, array $data): void {
                try {
                    FinanceDocumentReviewService::resolveFlag($record, auth()->user(), $data['flag_resolution_notes'] ?? null);
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Document flag could not be resolved')
                        ->body(collect($exception->errors())->flatten()->implode(' '))
                        ->send();

                    return;
                }

                Notification::make()->success()->title('Document flag resolved')->send();
            });
    }
}
