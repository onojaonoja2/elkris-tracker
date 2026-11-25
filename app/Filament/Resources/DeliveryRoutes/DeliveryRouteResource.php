<?php

namespace App\Filament\Resources\DeliveryRoutes;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\DeliveryRoutes\Pages\CreateDeliveryRoute;
use App\Filament\Resources\DeliveryRoutes\Pages\EditDeliveryRoute;
use App\Filament\Resources\DeliveryRoutes\Pages\ListDeliveryRoutes;
use App\Filament\Resources\DeliveryRoutes\Schemas\DeliveryRouteForm;
use App\Filament\Resources\DeliveryRoutes\Tables\DeliveryRoutesTable;
use App\Models\DeliveryRoute;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DeliveryRouteResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = DeliveryRoute::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $navigationLabel = 'Delivery Routes';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 82;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return DeliveryRouteForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DeliveryRoutesTable::configure($table);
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
            'index' => ListDeliveryRoutes::route('/'),
            'create' => CreateDeliveryRoute::route('/create'),
            'edit' => EditDeliveryRoute::route('/{record}/edit'),
        ];
    }
}
