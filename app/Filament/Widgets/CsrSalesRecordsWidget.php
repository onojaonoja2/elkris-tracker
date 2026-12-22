<?php

namespace App\Filament\Widgets;

use App\Models\SalesRecord;
use App\Services\SalesRecordService;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class CsrSalesRecordsWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'My Sales Records';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->hasAnyRole([
            'community_sales_representative',
            'merchandiser',
            'area_sales_manager',
            'regional_manager',
        ]) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(SalesRecord::where('agent_id', auth()->id()))
            ->columns([
                TextColumn::make('id')
                    ->label('Record #'),
                TextColumn::make('total_value')
                    ->label('Value')
                    ->money('NGN'),
                TextColumn::make('products')
                    ->label('Products')
                    ->formatStateUsing(fn ($products) => collect($products)->map(fn ($p) => "{$p['quantity']}x {$p['product_name']}")->implode(', '))
                    ->limit(40),
                TextColumn::make('status')
                    ->badge(),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->date(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('viewReceipt')
                    ->label('View Receipt')
                    ->icon('heroicon-o-photo')
                    ->color('info')
                    ->size('sm')
                    ->visible(fn (SalesRecord $record): bool => (bool) $record->receipt_path)
                    ->modalContent(fn (SalesRecord $record) => view('filament.sales-record-receipt', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (SalesRecord $record): array => [
                        ...($this->canReplaceReceipt($record) ? [$this->makeReplaceReceiptAction('replaceReceiptFromPreview')->cancelParentActions()] : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                $this->makeReplaceReceiptAction(),

                Action::make('viewCreditAuthorization')
                    ->label('Credit Authorization')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->size('sm')
                    ->visible(fn (SalesRecord $record): bool => $record->hasCreditAuthorization())
                    ->modalContent(fn (SalesRecord $record) => view('filament.credit-authorization', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (SalesRecord $record): array => [
                        ...($this->canReplaceCreditAuthorization($record) ? [$this->makeReplaceCreditAuthorizationAction('replaceCreditAuthorizationFromPreview')->cancelParentActions()] : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                $this->makeReplaceCreditAuthorizationAction(),
            ]);
    }

    private function canReplaceReceipt(SalesRecord $record): bool
    {
        return SalesRecordService::actorCanReplaceReceipt($record);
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
            ->visible(fn (SalesRecord $record): bool => $this->canReplaceReceipt($record))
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
            ->action(function (SalesRecord $record, array $data) {
                try {
                    SalesRecordService::replaceReceipt($record, $data, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body(collect($e->errors())->flatten()->implode(' ') ?: $e->getMessage())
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

    private function canReplaceCreditAuthorization(SalesRecord $record): bool
    {
        return SalesRecordService::actorCanReplaceCreditAuthorization($record);
    }

    private function makeReplaceCreditAuthorizationAction(string $name = 'replaceCreditAuthorization'): Action
    {
        return Action::make($name)
            ->label(fn (SalesRecord $record): string => $record->status === 'rejected'
                ? 'Re-upload Credit Authorization'
                : 'Replace Credit Authorization')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->size('sm')
            ->visible(fn (SalesRecord $record): bool => $this->canReplaceCreditAuthorization($record))
            ->form([
                FileUpload::make('credit_authorization_path')
                    ->label('Credit Authorization Document')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    ->disk('s3')
                    ->directory('receipts/credit-authorizations')
                    ->visibility('private')
                    ->storeFileNamesIn('credit_authorization_original_name')
                    ->required(),
            ])
            ->action(function (SalesRecord $record, array $data) {
                try {
                    SalesRecordService::replaceCreditAuthorization($record, $data, auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body(collect($e->errors())->flatten()->implode(' ') ?: $e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->title($record->fresh()->status === 'pending' ? 'Credit authorization resubmitted' : 'Credit authorization document replaced')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Replace Credit Authorization')
            ->modalDescription('Upload a corrected document. The previous file will be removed. Rejected sales return to the pending queue for review.');
    }
}
