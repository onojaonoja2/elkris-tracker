<?php

namespace App\Filament\Resources\Drivers\Schemas;

use App\Models\User;
use App\Rules\ElevenDigitPhoneNumber;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class DriverForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(150),

                TextInput::make('phone')
                    ->tel()
                    ->maxLength(11)
                    ->rule(new ElevenDigitPhoneNumber),

                TextInput::make('license_number')
                    ->maxLength(100),

                Select::make('user_id')
                    ->label('Linked User Account')
                    ->options(fn (): array => User::query()
                        ->active()
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable()
                    ->helperText('Optional. Link this driver to an existing user account.'),

                Toggle::make('is_active')
                    ->default(true),

                Textarea::make('notes')
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }
}
