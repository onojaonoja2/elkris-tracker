<?php

namespace App\Filament\Widgets;

use App\Models\DistributorInventory;
use App\Models\ProductType;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class MerchandiserDistributorInventoryWidget extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Distributor Inventory';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->check()
            && auth()->user()->hasRole('merchandiser')
            && auth()->user()->distributor_id !== null;
    }

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => DistributorInventory::query()
                ->where('distributor_id', auth()->user()->distributor_id)
                ->with('productType')
                ->orderBy('product_type_id'))
            ->columns([
                TextColumn::make('productType.name')
                    ->label('Product')
                    ->searchable(),
                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn (DistributorInventory $record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage)),
                TextColumn::make('quantity')
                    ->label('Available')
                    ->sortable(),
            ])
            ->defaultSort('product_type_id')
            ->paginated([10, 25, 50]);
    }
}
