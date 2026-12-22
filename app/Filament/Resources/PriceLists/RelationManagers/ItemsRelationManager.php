<?php

namespace App\Filament\Resources\PriceLists\RelationManagers;

use App\Filament\Resources\PriceLists\Support\PriceListItemFields;
use App\Models\ProductType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ItemsRelationManager extends RelationManager
{
    protected static string $relationship = 'items';

    protected static ?string $title = 'Prices';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components(PriceListItemFields::components())
            ->columns(2);
    }

    public function table(Table $table): Table
    {
        $canDelete = fn (): bool => auth()->user()?->hasAnyRole(['admin', 'general_manager', 'manager']) ?? false;

        return $table
            ->recordTitleAttribute('grammage')
            ->columns([
                TextColumn::make('productType.name')
                    ->label('Product')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn ($record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage)),

                TextColumn::make('unit_price')
                    ->label('Retail Piece')
                    ->money('NGN')
                    ->sortable(),

                TextColumn::make('carton_price')
                    ->label('Retail Carton')
                    ->money('NGN')
                    ->placeholder('—'),

                TextColumn::make('wholesale_piece_price')
                    ->label('Wholesale Piece')
                    ->money('NGN')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('wholesale_carton_price')
                    ->label('Wholesale Carton')
                    ->money('NGN')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('staff_piece_price')
                    ->label('Staff Piece')
                    ->money('NGN')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('staff_carton_price')
                    ->label('Staff Carton')
                    ->money('NGN')
                    ->placeholder('—')
                    ->toggleable(),

                TextColumn::make('effective_from')
                    ->label('Effective From')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('effective_to')
                    ->label('Effective To')
                    ->date('d/m/Y')
                    ->placeholder('—'),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->defaultSort('product_type_id')
            ->headerActions([
                CreateAction::make(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible($canDelete),
            ]);
    }
}
