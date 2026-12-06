<?php

namespace App\Filament\Widgets;

use App\Enums\StockTransferStatus;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class WarehouseIncomingDispatchesWidget extends TableWidget
{
    protected static ?int $sort = 8;

    protected static ?string $heading = 'Incoming Mini Warehouse Stock';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && (auth()->user()?->managesWarehouses() ?? false);
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        $warehouseIds = auth()->user()->managedWarehouses()->pluck('id');

        return $table
            ->query(fn (): Builder => StockTransfer::query()
                ->whereIn('to_warehouse_id', $warehouseIds)
                ->where('status', StockTransferStatus::Dispatched)
                ->with(['fromWarehouse', 'toWarehouse', 'items.productType'])
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('id')->label('Dispatch #'),
                TextColumn::make('fromWarehouse.name')->label('From'),
                TextColumn::make('toWarehouse.name')->label('To'),
                TextColumn::make('items')
                    ->label('Items')
                    ->getStateUsing(fn (StockTransfer $record): string => $record->items
                        ->map(fn ($item) => ($item->productType?->name ?? 'Unknown').' '.$item->grammage.'g x'.$item->quantity)
                        ->implode(', '))
                    ->wrap(),
                TextColumn::make('created_at')->label('Dispatched')->dateTime(),
            ])
            ->recordActions([
                Action::make('receive')
                    ->label('Receive')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Receive Stock')
                    ->modalDescription('Confirm that this stock has arrived at the mini warehouse.')
                    ->action(function (StockTransfer $record): void {
                        $items = $record->items->map(fn ($item): array => [
                            'item_id' => $item->id,
                            'accepted_quantity' => $item->quantity,
                            'rejected_quantity' => 0,
                        ])->all();

                        try {
                            StockTransferService::receive($record, $items);
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Receipt failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Stock received')->success()->send();
                        $this->dispatch('refresh-dashboard');
                    }),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50]);
    }
}
