<?php

namespace App\Filament\Widgets;

use App\Models\AgentStock;
use App\Models\ProductType;
use App\Services\PriceResolver;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class CsrStocksWidget extends TableWidget
{
    protected static ?int $sort = 1;

    protected static ?string $heading = 'My Stock';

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
            ->query(AgentStock::where('user_id', auth()->id()))
            ->columns([
                TextColumn::make('product_name')
                    ->label('Product')
                    ->searchable(),
                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn ($record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage)),
                TextColumn::make('quantity')
                    ->label('Quantity')
                    ->sortable(),

                TextColumn::make('retail_price')
                    ->label('Retail Price')
                    ->state(fn (AgentStock $record): ?float => PriceResolver::unitPriceForName($record->product_name, (int) $record->grammage))
                    ->money('NGN')
                    ->placeholder('—'),

                TextColumn::make('carton_price')
                    ->label('Carton Price')
                    ->state(fn (AgentStock $record): ?float => PriceResolver::cartonPriceForName($record->product_name, (int) $record->grammage))
                    ->money('NGN')
                    ->placeholder('—'),
            ])
            ->defaultSort('product_name');
    }
}
