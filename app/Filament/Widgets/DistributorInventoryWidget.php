<?php

namespace App\Filament\Widgets;

use App\Models\Distributor;
use App\Models\DistributorInventory;
use App\Models\ProductType;
use App\Models\StockCount;
use App\Support\ProductTypeOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class DistributorInventoryWidget extends TableWidget
{
    protected static ?int $sort = 6;

    protected static ?string $heading = 'Distributor Inventory Counts';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            'admin',
            'manager',
            'supervisor',
            'regional_manager',
            'area_sales_manager',
            'accountant',
        ]);
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        $user = auth()->user();

        return $table
            ->query(fn (): Builder => Distributor::query()
                ->with(['state', 'lga'])
                ->withCount('merchandisers')
                ->withSum('inventories as inventory_units', 'quantity')
                ->when($user->isStateSupervisor(), fn (Builder $query) => $query->where('state_id', $user->state_id))
                ->when($user->isRegionalManager(), fn (Builder $query) => $query->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id)))
                ->when($user->hasRole('accountant') && $user->sales_region_id, fn (Builder $query) => $query->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id)))
                ->when($user->isAreaSalesManager(), fn (Builder $query) => $query->whereIn('state_id', $user->assignedStates()->pluck('states.id')))
                ->orderBy('name'))
            ->columns([
                TextColumn::make('name')
                    ->label('Distributor')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('state.name')
                    ->label('State')
                    ->placeholder('-'),
                TextColumn::make('merchandisers_count')
                    ->label('Merchandisers')
                    ->numeric(),
                TextColumn::make('inventory_units')
                    ->label('Inventory Units')
                    ->numeric()
                    ->default(0),
                TextColumn::make('latest_count_status')
                    ->label('Latest Count')
                    ->getStateUsing(function (Distributor $record): string {
                        $count = StockCount::query()
                            ->where('distributor_id', $record->id)
                            ->latest()
                            ->first();

                        return $count?->status ?? 'Not counted';
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'approved' => 'success',
                        'pending' => 'warning',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->recordActions([
                Action::make('submitCount')
                    ->label('Submit Count')
                    ->icon('heroicon-o-clipboard-document-check')
                    ->color('primary')
                    ->visible(fn (): bool => ! auth()->user()->hasRole('accountant'))
                    ->form([
                        Toggle::make('is_additional_count')
                            ->label('Additional count (adds to existing inventory)')
                            ->default(false),
                        Repeater::make('items')
                            ->label('Physical Count')
                            ->schema([
                                Select::make('product_type_id')
                                    ->label('Product')
                                    ->options(fn (): array => ProductTypeOptions::forAgents())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn ($set) => $set('grammage', null)),
                                Select::make('grammage')
                                    ->label('Weight (g)')
                                    ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                                    ->required(),
                                TextInput::make('quantity')
                                    ->label('Quantity')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(0)
                                    ->required(),
                            ])
                            ->defaultItems(1)
                            ->minItems(1)
                            ->required(),
                        Textarea::make('notes')
                            ->label('Notes'),
                    ])
                    ->action(function (Distributor $record, array $data): void {
                        $count = StockCount::create([
                            'user_id' => auth()->id(),
                            'distributor_id' => $record->id,
                            'is_additional_count' => $data['is_additional_count'] ?? false,
                            'status' => 'pending',
                            'notes' => $data['notes'] ?? null,
                        ]);

                        foreach ($data['items'] as $item) {
                            $productType = ProductType::find($item['product_type_id']);

                            $count->items()->create([
                                'product_type_id' => $item['product_type_id'],
                                'product_name' => $productType?->name ?? 'Unknown',
                                'grammage' => $item['grammage'],
                                'quantity' => $item['quantity'],
                            ]);
                        }

                        Notification::make()
                            ->title('Distributor count submitted')
                            ->body('The count is awaiting accountant approval.')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    })
                    ->modalHeading('Submit Distributor Stock Count'),
                Action::make('viewInventory')
                    ->label('View Inventory')
                    ->icon('heroicon-o-cube')
                    ->color('gray')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(function (Distributor $record) {
                        $rows = DistributorInventory::query()
                            ->where('distributor_id', $record->id)
                            ->with('productType')
                            ->get();

                        return view('filament.distributor-inventory-modal', [
                            'distributor' => $record,
                            'rows' => $rows,
                        ]);
                    }),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50]);
    }
}
