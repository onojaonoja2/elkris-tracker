<?php

namespace App\Filament\Resources\StockAdjustments\Pages;

use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Services\StockAdjustmentService;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewStockAdjustment extends ViewRecord
{
    protected static string $resource = StockAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label('Approve Adjustment')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->isPending()
                    && (auth()->user()?->canApproveStockAdjustment() ?? false))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        StockAdjustmentService::approve($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Adjustment could not be approved')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Stock adjustment approved')->send();
                }),
            Action::make('reject')
                ->label('Reject Adjustment')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (): bool => $this->record->isPending()
                    && (auth()->user()?->canApproveStockAdjustment() ?? false))
                ->form([Textarea::make('reason')->required()])
                ->action(function (array $data): void {
                    try {
                        StockAdjustmentService::reject($this->record, auth()->user(), $data['reason']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Adjustment could not be rejected')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Stock adjustment rejected')->send();
                }),
        ];
    }
}
