<?php

namespace App\Filament\Resources\Warehouses\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

class WarehousesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'central' => 'Central',
                        'state' => 'State',
                        'mini' => 'Mini',
                        default => ucfirst($state),
                    })
                    ->color(fn (string $state) => match ($state) {
                        'central' => 'warning',
                        'mini' => 'success',
                        default => 'info',
                    }),

                TextColumn::make('modules')
                    ->label('Modules')
                    ->badge()
                    ->state(fn ($record): array => array_filter([
                        $record->has_production_module ? 'Production' : null,
                        $record->has_raw_material_module ? 'Raw Material' : null,
                    ]))
                    ->separator(',')
                    ->placeholder('—'),

                TextColumn::make('state.name')
                    ->label('State'),

                TextColumn::make('lga.name')
                    ->label('LGA'),

                TextColumn::make('manager.name')
                    ->label('Manager'),

                TextColumn::make('regionalManager.name')
                    ->label('Regional Manager')
                    ->placeholder('—'),

                TextColumn::make('salesPerson.name')
                    ->label('Sales Person'),

                TextColumn::make('is_active')
                    ->label('Active')
                    ->badge()
                    ->color(fn (bool $state) => $state ? 'success' : 'danger')
                    ->formatStateUsing(fn (bool $state) => $state ? 'Yes' : 'No')
                    ->visible(fn () => ! auth()->user()->hasRole('admin')),

                ToggleColumn::make('is_active')
                    ->label('Active')
                    ->visible(fn () => auth()->user()->hasRole('admin')),
            ])
            ->filters([
                //
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                EditAction::make()
                    ->visible(fn () => auth()->user()->hasRole('admin')),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn () => auth()->user()->hasRole('admin')),
                ]),
            ]);
    }
}
