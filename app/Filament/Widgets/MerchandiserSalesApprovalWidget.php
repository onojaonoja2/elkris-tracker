<?php

namespace App\Filament\Widgets;

use App\Filament\Traits\HasBreakdownViewAction;
use App\Models\SalesRecord;
use App\Services\SalesRecordService;
use App\Support\SalesScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class MerchandiserSalesApprovalWidget extends TableWidget
{
    use HasBreakdownViewAction;

    protected static ?int $sort = 5;

    protected static ?string $heading = 'Merchandiser Sales Approval';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            'admin',
            'manager',
            'supervisor',
            'regional_manager',
            'area_sales_manager',
        ]);
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        $merchandiserIds = SalesScope::for(auth()->user())->merchandiserIds();

        return $table
            ->query(fn () => SalesRecord::query()
                ->whereIn('agent_id', $merchandiserIds)
                ->where('status', '!=', 'rejected')
                ->with(['agent', 'distributor', 'warehouse', 'accountantFlagger', 'accountantFlagResolver'])
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('agent.name')
                    ->label('Merchandiser')
                    ->searchable(),
                TextColumn::make('distributor.name')
                    ->label('Distributor')
                    ->placeholder('-'),
                TextColumn::make('stock_source')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'distributor' => 'Distributor',
                        'warehouse' => 'Mini Warehouse',
                        'held' => 'Held Stock',
                        default => ucfirst((string) $state),
                    }),
                TextColumn::make('total_value')
                    ->label('Value')
                    ->money('NGN'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('accountant_flag')
                    ->label('Accountant Flag')
                    ->getStateUsing(fn (SalesRecord $record): string => $record->isFlaggedByAccountant()
                        ? 'Flagged'
                        : ($record->accountant_flag_resolved_at ? 'Resolved' : '-'))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Flagged' => 'danger',
                        'Resolved' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('accountant_flag_reason')
                    ->label('Issue')
                    ->limit(40)
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('field_approved_at')
                    ->label('Approved')
                    ->dateTime()
                    ->placeholder('-')
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Submitted')
                    ->dateTime(),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
                Action::make('fieldApprove')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (SalesRecord $record): bool => in_array($record->status, ['pending', 'receipt_uploaded'], true)
                        && $record->field_approved_at === null
                        && ! $record->isFlaggedByAccountant())
                    ->form([
                        Textarea::make('notes')
                            ->label('Approval Notes')
                            ->rows(2),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Approve Merchandiser Sale')
                    ->action(function (SalesRecord $record, array $data): void {
                        try {
                            SalesRecordService::fieldApproveMerchandiserSale($record, $data['notes'] ?? null, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Approval failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Merchandiser sale approved')->success()->send();
                    }),
                Action::make('fieldReject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (SalesRecord $record): bool => in_array($record->status, ['pending', 'receipt_uploaded'], true)
                        && $record->field_approved_at === null)
                    ->form([
                        Textarea::make('reason')
                            ->label('Reason for Rejection')
                            ->required()
                            ->rows(3),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Reject Merchandiser Sale')
                    ->action(function (SalesRecord $record, array $data): void {
                        try {
                            SalesRecordService::fieldRejectMerchandiserSale($record, $data['reason'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Rejection failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Merchandiser sale rejected and stock restored')->danger()->send();
                    }),
                Action::make('resolveFlag')
                    ->label('Resolve Flag')
                    ->icon('heroicon-o-check-badge')
                    ->color('info')
                    ->visible(fn (SalesRecord $record): bool => $record->isFlaggedByAccountant())
                    ->form([
                        Textarea::make('notes')
                            ->label('Clarification / Resolution Notes')
                            ->required()
                            ->rows(3),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Resolve Accountant Flag')
                    ->action(function (SalesRecord $record, array $data): void {
                        try {
                            SalesRecordService::resolveMerchandiserFlag($record, $data['notes'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Flag resolution failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Flag resolved — the sale can now be approved if appropriate')->success()->send();
                    }),
                Action::make('viewReceipt')
                    ->label('View Receipt')
                    ->icon('heroicon-o-photo')
                    ->color('gray')
                    ->visible(fn (SalesRecord $record): bool => (bool) $record->receipt_path)
                    ->modalContent(fn (SalesRecord $record) => view('filament.sales-record-receipt', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50]);
    }
}
