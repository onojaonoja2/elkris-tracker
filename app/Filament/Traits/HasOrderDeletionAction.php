<?php

namespace App\Filament\Traits;

use App\Models\Order;
use App\Models\User;
use App\Services\OrderDeletionService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

trait HasOrderDeletionAction
{
    protected function deleteOrderAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('Delete')
            ->visible(fn (Order $record): bool => auth()->user() instanceof User
                && $record->canBeDeletedBy(auth()->user()))
            ->modalHeading('Permanently delete this order')
            ->modalDescription('This removes the order, its items, dispatches and history, and reverses its effects on stock, balances and lifetime purchases. This cannot be undone.')
            ->action(function (Order $record, Action $action): void {
                try {
                    OrderDeletionService::delete($record, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Deletion failed')
                        ->body(collect($e->errors())->flatten()->implode(' '))
                        ->send();

                    $action->halt();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Order deleted')
                    ->body("Order #{$record->id} and all related records were removed.")
                    ->send();

                $this->dispatch('refresh-dashboard');
            });
    }
}
