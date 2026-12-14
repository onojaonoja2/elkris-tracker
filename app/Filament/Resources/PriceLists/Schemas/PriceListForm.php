<?php

namespace App\Filament\Resources\PriceLists\Schemas;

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
            ]);
    }
}
