<?php

namespace App\Filament\Resources\Vehicles;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Vehicles\Pages\CreateVehicle;
use App\Filament\Resources\Vehicles\Pages\EditVehicle;
use App\Filament\Resources\Vehicles\Pages\ListVehicles;
use App\Filament\Resources\Vehicles\Schemas\VehicleForm;
use App\Filament\Resources\Vehicles\Tables\VehiclesTable;
use App\Models\Vehicle;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class VehicleResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = Vehicle::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Vehicles';

    protected static ?string $recordTitleAttribute = 'plate_number';

    protected static ?int $navigationSort = 81;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return VehicleForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VehiclesTable::configure($table);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVehicles::route('/'),
            'create' => CreateVehicle::route('/create'),
            'edit' => EditVehicle::route('/{record}/edit'),
        ];
    }
}
