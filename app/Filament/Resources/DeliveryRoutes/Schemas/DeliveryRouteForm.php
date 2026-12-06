<?php

namespace App\Filament\Resources\DeliveryRoutes\Schemas;

use App\Models\State;
use App\Models\Warehouse;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DeliveryRouteForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(150),

                Select::make('origin_warehouse_id')
                    ->label('Origin Warehouse')
                    ->options(fn (): array => Warehouse::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable(),

                Select::make('destination_state_id')
                    ->label('Destination State')
                    ->options(fn (): array => State::query()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable(),

                Toggle::make('is_active')
                    ->default(true),

                Textarea::make('description')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }
}
