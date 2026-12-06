<?php

namespace App\Filament\Resources\Vehicles\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class VehicleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('plate_number')
                    ->label('Plate Number')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true),

                Select::make('type')
                    ->options([
                        'Truck' => 'Truck',
                        'Van' => 'Van',
                        'Bike' => 'Bike',
                        'Other' => 'Other',
                    ])
                    ->nullable(),

                TextInput::make('capacity')
                    ->maxLength(50)
                    ->placeholder('e.g. 3 tons'),

                Toggle::make('is_active')
                    ->default(true),

                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }
}
