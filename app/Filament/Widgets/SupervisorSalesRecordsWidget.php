<?php

namespace App\Filament\Widgets;

use App\Filament\Exports\SalesRecordExporter;
use App\Filament\Traits\HasBreakdownViewAction;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\SalesRecordService;
use App\Support\DashboardDateScope;
use App\Support\SalesScope;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class SupervisorSalesRecordsWidget extends TableWidget
{
    use HasBreakdownViewAction;

    protected static ?int $sort = 5;

    protected static ?string $heading = 'Recent Sales Records';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        [$from, $to] = DashboardDateScope::fromSession();

        $scope = SalesScope::for(auth()->user());
        $user = auth()->user();
        $agentIds = $scope->csrIds();

        if ($user?->hasRole('supervisor')) {
            $agentIds = array_values(array_unique([...$agentIds, ...$scope->asmIds()]));
        }

        return $table
            ->query(
                fn () => $scope->applyToSalesRecords(SalesRecord::query())
                    ->whereIn('agent_id', $agentIds)
                    ->whereBetween('created_at', [$from, $to])
                    ->with('agent')
            )
            ->columns([
                TextColumn::make('agent.name')
                    ->label('Agent')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('products')
                    ->label('Products')
                    ->formatStateUsing(fn ($products) => collect($products)->map(fn ($p) => "{$p['quantity']}x {$p['product_name']}")->implode(', '))
                    ->limit(40),

                TextColumn::make('total_value')
                    ->label('Value')
                    ->money('NGN')
                    ->sortable(),

                TextColumn::make('status')
                    ->badge(),

                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('agent_id')
                    ->label('Agent')
                    ->options(fn () => User::query()
                        ->whereIn('role', ['community_sales_representative', 'area_sales_manager'])
                        ->active()
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $agentId) => $query->where('agent_id', $agentId),
                    )),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
                Action::make('viewCreditAuthorization')
                    ->label('Credit Authorization')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->visible(fn (SalesRecord $record): bool => $record->hasCreditAuthorization())
                    ->modalContent(fn (SalesRecord $record) => view('filament.credit-authorization', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                Action::make('supervisorApprove')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->form([
                        Textarea::make('supervisor_notes')
                            ->label('Approval Notes'),
                    ])
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::supervisorApprove($record, $data['supervisor_notes'] ?? null, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Approval failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Sales record approved — forwarded to accountant')->success()->send();
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Approve Sales Record')
                    ->modalDescription('Confirm supervisor approval. The record will be forwarded to the accountant for final approval.')
                    ->visible(fn (SalesRecord $record): bool => $this->canSupervisorActOn($record)),

                Action::make('supervisorReject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label('Reason for Rejection')
                            ->required(),
                    ])
                    ->action(function (SalesRecord $record, array $data) {
                        try {
                            SalesRecordService::supervisorReject($record, $data['rejection_reason'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Rejection failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Sales record rejected and stock restored')->danger()->send();
                    })
                    ->visible(fn (SalesRecord $record): bool => $this->canSupervisorActOn($record))
                    ->requiresConfirmation(),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(SalesRecordExporter::class),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50]);
    }

    private function canSupervisorActOn(SalesRecord $record): bool
    {
        if (! in_array($record->status, ['pending', 'receipt_uploaded'], true)
            || $record->supervisor_verified_at !== null) {
            return false;
        }

        if (! $record->agent?->isAreaSalesManager()) {
            return true;
        }

        $actor = auth()->user();

        return $actor?->hasRole('supervisor') === true
            && (int) $actor->id !== (int) $record->agent_id;
    }
}
