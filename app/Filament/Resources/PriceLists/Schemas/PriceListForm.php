<?php

namespace App\Filament\Resources\PriceLists\Schemas;

use App\Filament\Resources\PriceLists\Support\PriceListItemFields;
use App\Models\ProductType;
use Carbon\Carbon;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PriceListForm
{
    public static function configure(Schema $schema): Schema
    {
        $canManageList = fn (string $operation): bool => match ($operation) {
            'create' => auth()->user()?->hasAnyRole([
                'admin',
                'general_manager',
                'manager',
                'accountant',
                'general_accountant',
            ]) ?? false,
            default => auth()->user()?->hasAnyRole(['admin', 'general_manager', 'manager']) ?? false,
        };

        return $schema
            ->components([
                Section::make('Price List Details')
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->maxLength(150)
                            ->disabled(fn (string $operation): bool => ! $canManageList($operation))
                            ->dehydrated(),

                        TextInput::make('code')
                            ->required()
                            ->maxLength(50)
                            ->unique(ignoreRecord: true)
                            ->disabled(fn (string $operation): bool => ! $canManageList($operation))
                            ->dehydrated(),

                        TextInput::make('currency')
                            ->required()
                            ->default('NGN')
                            ->maxLength(3)
                            ->disabled(fn (string $operation): bool => ! $canManageList($operation))
                            ->dehydrated(),

                        Toggle::make('is_default')
                            ->label('Default list')
                            ->helperText('The default list supplies prices to orders and sales.')
                            ->disabled(fn (string $operation): bool => ! $canManageList($operation))
                            ->dehydrated(),

                        Toggle::make('is_active')
                            ->default(true)
                            ->disabled(fn (string $operation): bool => ! $canManageList($operation))
                            ->dehydrated(),

                        Textarea::make('notes')
                            ->rows(3)
                            ->columnSpanFull()
                            ->disabled(fn (string $operation): bool => ! $canManageList($operation))
                            ->dehydrated(),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Repeater::make('items')
                    ->label('Price Items')
                    ->schema(PriceListItemFields::components())
                    ->columns(2)
                    ->defaultItems(0)
                    ->minItems(0)
                    ->addActionLabel('Add Product Price')
                    ->visible(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (string $operation): bool => $operation === 'create')
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        if (! is_array($value)) {
                            return;
                        }

                        $seen = [];

                        foreach ($value as $row) {
                            if (! is_array($row)) {
                                continue;
                            }

                            $productTypeId = (int) ($row['product_type_id'] ?? 0);
                            $grammage = (int) ($row['grammage'] ?? 0);

                            if (! $productTypeId || ! $grammage) {
                                continue;
                            }

                            $productType = ProductType::find($productTypeId);

                            if (! $productType) {
                                $fail('One or more selected products could not be found.');

                                return;
                            }

                            $validGrammages = collect($productType->availableGrammageEntries())
                                ->pluck('grammage')
                                ->map(fn ($grammage): int => (int) $grammage)
                                ->all();

                            if (! in_array($grammage, $validGrammages, true)) {
                                $fail("The selected weight is not available for {$productType->name}.");

                                return;
                            }

                            $effectiveFrom = Carbon::parse(($row['effective_from'] ?? null) ?: now())->toDateString();
                            $key = "{$productTypeId}|{$grammage}|{$effectiveFrom}";

                            if (isset($seen[$key])) {
                                $fail('Duplicate product, weight and effective date rows are not allowed.');

                                return;
                            }

                            $seen[$key] = true;
                        }
                    })
                    ->columnSpanFull(),
            ]);
    }
}
