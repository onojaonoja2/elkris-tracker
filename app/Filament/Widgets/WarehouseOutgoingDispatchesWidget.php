<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasBreakdownViewAction;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Support\DashboardDateScope;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class WarehouseOutgoingDispatchesWidget extends TableWidget
{
    use HasBreakdownViewAction;

    protected static ?string $heading = 'Dispatched Stocks Awaiting Receipt Confirmation';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->canManageWarehouses() ?? false;
    }

    public function table(Table $table): Table
    {
        $warehouseIds = auth()->user()->managedWarehouses()->pluck('id');

        return $table
            ->query(
                fn (): Builder => DashboardDateScope::scope(
                    StockTransfer::whereIn('from_warehouse_id', $warehouseIds)
                        ->where('status', 'dispatched')
                        ->orderBy('created_at', 'desc'),
                    'created_at'
                )
            )
            ->columns([
                TextColumn::make('id')
                    ->label('Ref #'),
                TextColumn::make('toWarehouse.name')
                    ->label('To Warehouse')
                    ->placeholder('-'),
                TextColumn::make('toAgent.name')
                    ->label('To Agent')
                    ->placeholder('-'),
                TextColumn::make('dispatcher.name')
                    ->label('Dispatched By'),
                TextColumn::make('items')
                    ->label('Items')
                    ->formatStateUsing(fn (StockTransfer $record): string => $record->items->map(
                        fn ($item) => ($item->productType?->name ?? '').' x'.$item->quantity
                    )->implode(', '))
                    ->limit(60),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime(),
                TextColumn::make('notes')
                    ->label('Notes')
                    ->placeholder('-')
                    ->limit(40),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
                Action::make('printPdf')
                    ->label('Print')
                    ->icon('heroicon-o-printer')
                    ->action(function (StockTransfer $record) {
                        $pdf = Pdf::loadView('pdf.dispatch-note', ['transfer' => $record]);

                        return response()->streamDownload(
                            fn () => print ($pdf->output()),
                            "dispatch-note-{$record->id}.pdf"
                        );
                    }),
                Action::make('cancelDispatch')
                    ->label('Cancel Dispatch')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Cancel Dispatch')
                    ->modalDescription('The dispatched stock will be returned to this warehouse\'s inventory.')
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason for Cancellation')
                            ->required(),
                    ])
                    ->action(function (StockTransfer $record, array $data): void {
                        try {
                            StockTransferService::cancel($record, $data['reason'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->title('Cancellation failed')
                                ->body(collect($e->errors())->flatten()->first() ?? $e->getMessage())
                                ->danger()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Dispatch cancelled and stock returned')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),
            ])
            ->paginated(20);
    }
}
