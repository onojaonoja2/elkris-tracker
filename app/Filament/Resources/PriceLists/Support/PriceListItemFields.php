<?php

namespace App\Filament\Resources\PriceLists\Support;

use App\Models\ProductType;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class PriceListItemFields
{
    /**
     * @return array<int, mixed>
     */
    public static function components(): array
    {
        $canSetPiece = fn (): bool => auth()->user()?->canSetUnitPrice() ?? false;
        $canSetCarton = fn (): bool => auth()->user()?->canSetSystemCartonPrice() ?? false;

        return [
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

            Section::make('Retail Prices')
                ->schema([
                    TextInput::make('unit_price')
                        ->label('Retail Piece Price (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->required()
                        ->minValue(0.01)
                        ->disabled(fn (): bool => ! $canSetPiece()),

                    TextInput::make('carton_price')
                        ->label('Retail Carton Price (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->nullable()
                        ->disabled(fn (): bool => ! $canSetCarton())
                        ->helperText('Optional. If blank, cartons are priced from the retail piece price.'),
                ])
                ->columns(2)
                ->columnSpanFull(),

            Section::make('Wholesale Prices')
                ->description('Leave blank to fall back to retail pricing.')
                ->schema([
                    TextInput::make('wholesale_piece_price')
                        ->label('Wholesale Piece Price (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->nullable()
                        ->disabled(fn (): bool => ! $canSetPiece()),

                    TextInput::make('wholesale_carton_price')
                        ->label('Wholesale Carton Price (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->nullable()
                        ->disabled(fn (): bool => ! $canSetCarton())
                        ->helperText('Optional. If blank, cartons use the wholesale piece price × carton quantity.'),
                ])
                ->columns(2)
                ->columnSpanFull(),

            Section::make('Staff Prices')
                ->description('Leave blank to fall back to retail pricing.')
                ->schema([
                    TextInput::make('staff_piece_price')
                        ->label('Staff Piece Price (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->nullable()
                        ->disabled(fn (): bool => ! $canSetPiece()),

                    TextInput::make('staff_carton_price')
                        ->label('Staff Carton Price (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->nullable()
                        ->disabled(fn (): bool => ! $canSetCarton())
                        ->helperText('Optional. If blank, cartons use the staff piece price × carton quantity.'),
                ])
                ->columns(2)
                ->columnSpanFull(),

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
        ];
    }
}
