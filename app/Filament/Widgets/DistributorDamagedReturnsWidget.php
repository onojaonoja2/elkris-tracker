<?php

namespace App\Filament\Widgets;

use App\Models\DamagedStockReturn;
use App\Models\Distributor;
use App\Models\ProductType;
use App\Services\DistributorInventoryService;
use App\Support\ProductTypeOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class DistributorDamagedReturnsWidget extends TableWidget
{
    protected static ?int $sort = 7;

    protected static ?string $heading = 'Distributor Damaged Returns';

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
        $user = auth()->user();

        return $table
            ->query(fn (): Builder => DamagedStockReturn::query()
                ->whereNotNull('distributor_id')
                ->where('status', 'pending')
                ->whereNull('supervisor_approved_by')
                ->with(['distributor', 'productType'])
                ->when($user->isStateSupervisor(), fn (Builder $query) => $query->whereHas('distributor', fn (Builder $query) => $query->where('state_id', $user->state_id)))
                ->when($user->isRegionalManager(), fn (Builder $query) => $query->whereHas('distributor.state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id)))
                ->when($user->isAreaSalesManager(), fn (Builder $query) => $query->whereHas('distributor', fn (Builder $query) => $query->whereIn('state_id', $user->assignedStates()->pluck('states.id'))))
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('distributor.name')->label('Distributor'),
                TextColumn::make('productType.name')->label('Product'),
                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn (DamagedStockReturn $record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage)),
                TextColumn::make('quantity')->label('Qty'),
                TextColumn::make('reason')->label('Reason')->limit(40),
                TextColumn::make('created_at')->label('Date')->dateTime(),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalHeading('Approve Distributor Damaged Return')
                    ->modalDescription('The distributor inventory will be reduced by this quantity.')
                    ->action(function (DamagedStockReturn $record): void {
                        try {
                            DistributorInventoryService::reduceForDamagedReturn($record);
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Approval failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        $record->update([
                            'status' => 'approved',
                            'approved_by' => auth()->id(),
                            'approved_at' => now(),
                            'supervisor_approved_by' => auth()->id(),
                            'supervisor_approved_at' => now(),
                        ]);

                        Notification::make()->title('Damaged return approved and inventory reduced')->success()->send();
                    }),
                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->form([
                        Textarea::make('rejection_reason')->required(),
                    ])
                    ->action(function (DamagedStockReturn $record, array $data): void {
                        $record->update([
                            'status' => 'rejected',
                            'rejection_reason' => $data['rejection_reason'],
                            'supervisor_approved_by' => auth()->id(),
                            'supervisor_approved_at' => now(),
                        ]);

                        Notification::make()->title('Damaged return rejected')->danger()->send();
                    }),
            ])
            ->headerActions([
                Action::make('recordReturn')
                    ->label('Record Distributor Damage')
                    ->icon('heroicon-o-exclamation-triangle')
                    ->color('warning')
                    ->form([
                        Select::make('distributor_id')
                            ->label('Distributor')
                            ->options(fn (): array => $this->distributorOptions())
                            ->searchable()
                            ->required(),
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn (): array => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('grammage', null)),
                        Select::make('grammage')
                            ->label('Weight')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->required(),
                        TextInput::make('quantity')
                            ->label('Quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                        Textarea::make('reason')
                            ->label('Reason')
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $productType = ProductType::find($data['product_type_id']);

                        DamagedStockReturn::create([
                            'user_id' => auth()->id(),
                            'distributor_id' => $data['distributor_id'],
                            'product_type_id' => $data['product_type_id'],
                            'grammage' => $data['grammage'],
                            'quantity' => $data['quantity'],
                            'reason' => $data['reason'],
                            'status' => 'pending',
                            'source' => 'distributor',
                        ]);

                        Notification::make()
                            ->title('Distributor damaged return recorded')
                            ->body('Approve it to reduce the distributor inventory.')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    })
                    ->modalHeading('Record Distributor Damaged Return'),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50]);
    }

    /**
     * @return array<int, string>
     */
    private function distributorOptions(): array
    {
        $user = auth()->user();

        return Distributor::query()
            ->when($user->isStateSupervisor(), fn (Builder $query) => $query->where('state_id', $user->state_id))
            ->when($user->isRegionalManager(), fn (Builder $query) => $query->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id)))
            ->when($user->isAreaSalesManager(), fn (Builder $query) => $query->whereIn('state_id', $user->assignedStates()->pluck('states.id')))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }
}
