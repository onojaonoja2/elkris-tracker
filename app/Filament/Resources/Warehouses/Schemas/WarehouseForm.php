<?php

namespace App\Filament\Resources\Warehouses\Schemas;

use App\Models\City;
use App\Models\Lga;
use App\Models\State;
use App\Models\User;
use App\Rules\ElevenDigitPhoneNumber;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class WarehouseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->maxLength(200),

                Select::make('type')
                    ->options([
                        'central' => 'Central Warehouse',
                        'state' => 'State Warehouse',
                        'mini' => 'Mini Warehouse',
                    ])
                    ->required()
                    ->default('state')
                    ->live(),

                Toggle::make('has_production_module')
                    ->label('Production Module')
                    ->helperText('Allows this warehouse to hold produced items and receive production output.')
                    ->default(false)
                    ->live(),

                Toggle::make('has_raw_material_module')
                    ->label('Raw Material Module')
                    ->helperText('Allows this warehouse to hold raw materials.')
                    ->default(false)
                    ->live(),

                TextInput::make('phone')
                    ->tel()
                    ->maxLength(11)
                    ->rule(new ElevenDigitPhoneNumber),

                Select::make('state_id')
                    ->label('State')
                    ->options(fn () => State::pluck('name', 'id'))
                    ->searchable()
                    ->required()
                    ->live(debounce: 300)
                    ->afterStateUpdated(function (Set $set) {
                        $set('lga_id', null);
                        $set('city_id', null);
                    }),

                Select::make('lga_id')
                    ->label('LGA')
                    ->options(fn (Get $get) => $get('state_id')
                        ? Lga::where('state_id', $get('state_id'))->pluck('name', 'id')
                        : [])
                    ->searchable()
                    ->live(debounce: 300)
                    ->afterStateUpdated(fn (Set $set) => $set('city_id', null)),

                Select::make('city_id')
                    ->label('City')
                    ->options(fn (Get $get) => $get('lga_id')
                        ? City::where('lga_id', $get('lga_id'))->pluck('name', 'id')
                        : [])
                    ->searchable(),

                Textarea::make('address')
                    ->columnSpanFull(),

                Select::make('manager_id')
                    ->label(fn (Get $get): string => $get('type') === 'mini' ? 'Mini Warehouse Manager' : 'Warehouse Manager')
                    ->options(fn (Get $get) => User::whereIn('role', $get('type') === 'mini'
                        ? ['regional_manager', 'area_sales_manager']
                        : ['warehouse_manager', 'production_management', 'admin'])
                        ->pluck('name', 'id'))
                    ->searchable()
                    ->required(fn (Get $get): bool => $get('type') === 'mini')
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if ($get('type') !== 'mini' || blank($value)) {
                            return;
                        }

                        $manager = User::find($value);
                        $state = State::find($get('state_id'));

                        if (! $manager?->hasAnyRole(['regional_manager', 'area_sales_manager'])) {
                            $fail('Select a Regional Manager or Area Sales Manager for a mini warehouse.');

                            return;
                        }

                        if (! $state) {
                            return;
                        }

                        if ($manager->isRegionalManager() && (int) $state->sales_region_id !== (int) $manager->sales_region_id) {
                            $fail('The mini warehouse state does not belong to the Regional Manager\'s region.');
                        }

                        if ($manager->isAreaSalesManager() && ! $manager->assignedStates()->whereKey($state->id)->exists()) {
                            $fail('The mini warehouse state is not assigned to this Area Sales Manager.');
                        }
                    })
                    ->nullable(),

                Select::make('regional_manager_id')
                    ->label('Regional Manager in Charge')
                    ->options(fn () => User::where('role', 'regional_manager')
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->searchable()
                    ->nullable()
                    ->helperText('The Regional Manager whose sales region covers this warehouse. They gain warehouse sales, dispatch and stock oversight.')
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if (blank($value)) {
                            return;
                        }

                        $manager = User::find($value);
                        $state = State::find($get('state_id'));

                        if (! $manager?->isRegionalManager()) {
                            $fail('Select a valid Regional Manager.');

                            return;
                        }

                        if (! $state) {
                            return;
                        }

                        if ((int) $state->sales_region_id !== (int) $manager->sales_region_id) {
                            $fail('The warehouse state does not belong to the Regional Manager\'s sales region.');
                        }
                    }),

                Select::make('sales_person_id')
                    ->label('Sales Person')
                    ->options(fn () => User::where('role', 'sales')->pluck('name', 'id'))
                    ->searchable()
                    ->nullable(),

                Toggle::make('is_active')
                    ->label('Active')
                    ->default(true),
            ]);
    }
}
