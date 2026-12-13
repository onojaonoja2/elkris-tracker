<?php

namespace App\Filament\Resources\PriceLists\RelationManagers;

use App\Models\ProductType;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
            ->components([
                Select::make('product_type_id')
                    ->label('Product')
                    ->options(fn (): array => ProductType::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set): mixed => $set('grammage', null)),

                Select::make('grammage')
                    ->label('Weight')
                    ->options(function (Get $get): array {
                        $productType = ProductType::find($get('product_type_id'));

                        if (! $productType) {
                            return [];
                        }

                        return collect($productType->availableGrammageEntries())
                            ->mapWithKeys(fn (array $entry): array => [
                                (string) $entry['grammage'] => ProductType::formatGrammageEntry($entry),
                            ])
                            ->all();
                    })
                    ->searchable()
                    ->required(),

                TextInput::make('unit_price')
                    ->label('Unit Price (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->required()
                    ->minValue(0.01)
                    ->disabled(fn (): bool => ! (auth()->user()?->canSetUnitPrice() ?? false))
                    ->helperText('Approved retail unit price.'),

                TextInput::make('carton_price')
                    ->label('System-wide Carton Price (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->minValue(0)
                    ->nullable()
                    ->disabled(fn (): bool => ! (auth()->user()?->canSetSystemCartonPrice() ?? false))
                    ->helperText('Optional default. A carton price set on an order/sale overrides this value.'),

                DatePicker::make('effective_from')
                    ->label('Effective From')
                    ->required()
                    ->default(now())
                    ->native(false)
                    ->displayFormat('d/m/Y'),

                DatePicker::make('effective_to')
                    ->label('Effective To')
                    ->nullable()
                    ->after('effective_from')
                    ->native(false)
                    ->displayFormat('d/m/Y'),

                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),

                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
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
                    ->label('Unit Price')
                    ->money('NGN')
                    ->sortable(),

                TextColumn::make('carton_price')
                    ->label('Carton Price')
                    ->money('NGN')
                    ->placeholder('—'),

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
