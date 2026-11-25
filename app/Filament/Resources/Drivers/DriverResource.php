<?php

namespace App\Filament\Resources\Drivers;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Drivers\Pages\CreateDriver;
use App\Filament\Resources\Drivers\Pages\EditDriver;
use App\Filament\Resources\Drivers\Pages\ListDrivers;
use App\Filament\Resources\Drivers\Schemas\DriverForm;
use App\Filament\Resources\Drivers\Tables\DriversTable;
use App\Models\Driver;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DriverResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = Driver::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'Drivers';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 80;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return DriverForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DriversTable::configure($table);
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
            'index' => ListDrivers::route('/'),
            'create' => CreateDriver::route('/create'),
            'edit' => EditDriver::route('/{record}/edit'),
        ];
    }
}
