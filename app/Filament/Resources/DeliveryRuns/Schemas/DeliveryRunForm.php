<?php

namespace App\Filament\Resources\DeliveryRuns\Schemas;

use App\Enums\DeliveryRunStatus;
use App\Models\DeliveryRoute;
use App\Models\DeliveryRun;
use App\Models\Driver;
use App\Models\Vehicle;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DeliveryRunForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Run Details')
                    ->schema([
                        DatePicker::make('run_date')
                            ->label('Run Date')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->disabled(fn (?DeliveryRun $record): bool => $record !== null && ! $record->canBeEdited())
                            ->required(),

                        Hidden::make('status')
                            ->default(DeliveryRunStatus::Planned->value),

                        Select::make('driver_id')
                            ->label('Driver')
                            ->options(fn (): array => Driver::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->disabled(fn (?DeliveryRun $record): bool => $record !== null && ! $record->canBeEdited())
                            ->nullable(),

                        Select::make('vehicle_id')
                            ->label('Vehicle')
                            ->options(fn (): array => Vehicle::query()
                                ->where('is_active', true)
                                ->orderBy('plate_number')
                                ->pluck('plate_number', 'id')
                                ->all())
                            ->searchable()
                            ->disabled(fn (?DeliveryRun $record): bool => $record !== null && ! $record->canBeEdited())
                            ->nullable(),

                        Select::make('delivery_route_id')
                            ->label('Route')
                            ->options(fn (): array => DeliveryRoute::query()
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->all())
                            ->searchable()
                            ->disabled(fn (?DeliveryRun $record): bool => $record !== null && ! $record->canBeEdited())
                            ->nullable(),

                        TextInput::make('provider_name')
                            ->label('Logistics Provider')
                            ->helperText('Optional. Use when a third-party provider handles this run.')
                            ->maxLength(150)
                            ->disabled(fn (?DeliveryRun $record): bool => $record !== null && ! $record->canBeEdited()),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Textarea::make('notes')
                    ->rows(3)
                    ->columnSpanFull()
                    ->disabled(fn (?DeliveryRun $record): bool => $record !== null && ! $record->canBeEdited()),
            ]);
    }
}
