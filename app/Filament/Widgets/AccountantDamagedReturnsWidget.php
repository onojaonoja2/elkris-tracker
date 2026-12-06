<?php

namespace App\Filament\Widgets;

use App\Enums\UserRole;
use App\Filament\Traits\HasBreakdownViewAction;
use App\Models\AgentStock;
use App\Models\DamagedStockReturn;
use App\Models\ProductType;
use App\Support\AccountantScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\On;

class AccountantDamagedReturnsWidget extends TableWidget
{
    use HasBreakdownViewAction;

    protected static ?string $heading = 'Pending Damaged Stock Returns';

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
            ->query(fn () => AccountantScope::for(auth()->user())->applyToDamagedReturns(
                DamagedStockReturn::where('status', 'pending')
                    ->whereNull('distributor_id')
                    ->whereNull('accountant_approved_by')
                    ->where(function ($query) {
                        $query->whereNotNull('supervisor_approved_by')
                            ->orWhereDoesntHave('user', fn ($query) => $query->where('role', UserRole::CommunitySalesRepresentative->value));
                    })
            )->orderBy('created_at', 'desc'))
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Returned By'),
                TextColumn::make('warehouse.name')
                    ->label('Warehouse'),
                TextColumn::make('productType.name')
                    ->label('Product'),
                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn ($record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage)),
                TextColumn::make('quantity')
                    ->label('Qty'),
                TextColumn::make('reason')
                    ->label('Reason')
                    ->limit(40),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime(),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
                Action::make('approveDamagedReturn')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Approve Damaged Stock Return')
                    ->modalDescription('This approves the damaged stock return and deducts stock from the agent.')
                    ->action(function (DamagedStockReturn $record) {
                        DB::transaction(function () use ($record) {
                            $agentStock = AgentStock::where('user_id', $record->user_id)
                                ->where(function ($q) use ($record) {
                                    $q->where('product_type_id', $record->product_type_id)
                                        ->orWhere('product_name', $record->productType?->name);
                                })
                                ->where('grammage', $record->grammage)
                                ->first();

                            if ($agentStock) {
                                $agentStock->decrement('quantity', $record->quantity);
                            }

                            $record->update([
                                'status' => 'approved',
                                'accountant_approved_by' => auth()->id(),
                                'accountant_approved_at' => now(),
                            ]);
                        });

                        Notification::make()->title('Damaged stock return approved and agent stock deducted')->success()->send();
                    }),

                Action::make('rejectDamagedReturn')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('rejection_reason')
                            ->label('Reason for Rejection')
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->modalHeading('Reject Damaged Stock Return')
                    ->action(function (DamagedStockReturn $record, array $data) {
                        $record->update([
                            'status' => 'rejected',
                            'accountant_approved_by' => auth()->id(),
                            'accountant_approved_at' => now(),
                            'rejection_reason' => $data['rejection_reason'],
                        ]);

                        Notification::make()->title('Damaged stock return rejected')->danger()->send();
                    }),
            ])
            ->paginated(10);
    }
}
