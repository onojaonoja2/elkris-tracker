<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasBreakdownViewAction;
use App\Models\StockTransfer;
use App\Services\StockTransferService;
use App\Support\AccountantScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class AccountantStockReceiveRequestsWidget extends TableWidget
{
    use HasBreakdownViewAction;

    protected static ?string $heading = 'Pending Stock Receive Requests';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isFinanceViewer() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => AccountantScope::for(auth()->user())
                ->applyToStockTransfers(StockTransfer::where('status', 'requested')->where('requires_approval', true))
                ->orderBy('created_at', 'desc'))
            ->columns([
                TextColumn::make('id')
                    ->label('ID')
                    ->sortable(),
                TextColumn::make('toWarehouse.name')
                    ->label('To Warehouse')
                    ->searchable(),
                TextColumn::make('toAgent.name')
                    ->label('To Agent')
                    ->placeholder('-'),
                TextColumn::make('source_type')
                    ->label('Source')
                    ->formatStateUsing(function (string $state): string {
                        return match ($state) {
                            'warehouse' => 'Internal',
                            'supervisor_dispatch' => 'Supervisor Dispatch',
                            default => 'External',
                        };
                    }),
                TextColumn::make('source_name')
                    ->label('Source Name')
                    ->placeholder('-'),
                TextColumn::make('items')
                    ->label('Items')
                    ->formatStateUsing(fn ($record): string => $record->items->count().' item(s)'),
                TextColumn::make('requester.name')
                    ->label('Requested By'),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime(),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
                Action::make('viewDispatchPapers')
                    ->label('View Papers')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->visible(fn (StockTransfer $record) => $record->dispatch_papers_path)
                    ->action(function (StockTransfer $record) {
                        $paths = json_decode($record->dispatch_papers_path, true);
                        if (! is_array($paths)) {
                            $paths = [$record->dispatch_papers_path];
                        }

                        $html = '<div class="space-y-4">';
                        foreach ($paths as $path) {
                            $url = asset('storage/'.$path);
                            if (str_ends_with(strtolower($path), '.pdf')) {
                                $html .= '<iframe src="'.$url.'" class="w-full h-96 rounded-lg border"></iframe>';
                            } else {
                                $html .= '<img src="'.$url.'" class="max-w-full rounded-lg border" />';
                            }
                        }
                        $html .= '</div>';

                        return $html;
                    })
                    ->modalHeading('Dispatch Papers')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('approveReceive')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Approve Stock Receive')
                    ->modalDescription('This will add the stock to the destination warehouse inventory.')
                    ->action(function (StockTransfer $record) {
                        $itemsData = $record->items->map(fn ($item) => [
                            'item_id' => $item->id,
                            'accepted_quantity' => $item->quantity,
                            'rejected_quantity' => 0,
                        ])->toArray();

                        StockTransferService::receive($record, $itemsData);

                        $record->update([
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                        ]);

                        Notification::make()->title('Stock receive approved and inventory updated')->success()->send();
                    }),

                Action::make('rejectReceive')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label('Reason for Rejection')
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Reject Stock Receive')
                    ->action(function (StockTransfer $record, array $data) {
                        $record->update([
                            'status' => 'cancelled',
                            'rejection_reason' => $data['rejection_reason'],
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                        ]);

                        Notification::make()->title('Stock receive request rejected')->danger()->send();
                    }),
            ])
            ->paginated(10);
    }
}
