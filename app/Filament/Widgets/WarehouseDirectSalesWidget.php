<?php

namespace App\Filament\Widgets;

use App\Models\SalesRecord;
use App\Services\SalesRecordService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class WarehouseDirectSalesWidget extends BaseWidget
{
    protected static ?string $heading = 'My Direct Sales';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->canManageWarehouses() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => SalesRecord::query()
                ->where('agent_id', auth()->id())
                ->whereNotNull('warehouse_id')
                ->orderBy('created_at', 'desc'))
            ->columns([
                TextColumn::make('id')
                    ->label('Sale #')
                    ->sortable(),
                TextColumn::make('customer_name')
                    ->label('Customer')
                    ->placeholder('-')
                    ->searchable(),
                TextColumn::make('products')
                    ->label('Items')
                    ->formatStateUsing(fn ($products) => collect($products ?? [])->map(fn ($p) => "{$p['quantity']}x {$p['product_name']}")->implode(', '))
                    ->limit(50),
                TextColumn::make('warehouse.name')
                    ->label('Warehouse')
                    ->placeholder('-'),
                TextColumn::make('total_value')
                    ->label('Total (₦)')
                    ->money('NGN'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state)))
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime(),
            ])
            ->recordActions([
                Action::make('viewReceipt')
                    ->label('View Receipt')
                    ->icon('heroicon-o-photo')
                    ->color('info')
                    ->visible(fn (SalesRecord $record) => $record->receipt_path)
                    ->modalContent(fn (SalesRecord $record) => view('filament.sales-record-receipt', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (SalesRecord $record): array => [
                        ...(SalesRecordService::actorCanReplaceReceipt($record)
                            ? [$this->makeReplaceReceiptAction('replaceReceiptFromPreview')->cancelParentActions()]
                            : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                $this->makeReplaceReceiptAction(),
            ])
            ->paginated([10, 25]);
    }

    private function makeReplaceReceiptAction(string $name = 'replaceReceipt'): Action
    {
        return Action::make($name)
            ->label(fn (SalesRecord $record): string => $record->status === 'rejected'
                ? 'Re-upload Receipt'
                : 'Replace Receipt')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->size('sm')
            ->visible(fn (SalesRecord $record): bool => SalesRecordService::actorCanReplaceReceipt($record))
            ->form([
                FileUpload::make('receipt_path')
                    ->label('Payment Receipt / Slip')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/sales-records')
                    ->visibility('private')
                    ->imageEditor()
                    ->storeFileNamesIn('receipt_original_name')
                    ->required(),
            ])
            ->action(function (SalesRecord $record, array $data): void {
                try {
                    SalesRecordService::replaceReceipt($record, $data, auth()->id());
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body(collect($exception->errors())->flatten()->implode(' ') ?: $exception->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->title($record->fresh()->status === 'pending' ? 'Receipt resubmitted' : 'Receipt replaced')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Replace Receipt')
            ->modalDescription('Upload a corrected receipt. The previous file will be removed. Rejected sales return to the pending queue for review.');
    }
}
