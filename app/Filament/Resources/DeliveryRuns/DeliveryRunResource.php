<?php

namespace App\Filament\Resources\DeliveryRuns;

use App\Enums\DeliveryStopStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\DeliveryRuns\Pages\CreateDeliveryRun;
use App\Filament\Resources\DeliveryRuns\Pages\EditDeliveryRun;
use App\Filament\Resources\DeliveryRuns\Pages\ListDeliveryRuns;
use App\Filament\Resources\DeliveryRuns\RelationManagers\StopsRelationManager;
use App\Filament\Resources\DeliveryRuns\Schemas\DeliveryRunForm;
use App\Filament\Resources\DeliveryRuns\Tables\DeliveryRunsTable;
use App\Models\DeliveryRun;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DeliveryRunResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = DeliveryRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?string $navigationLabel = 'Delivery Runs';

    protected static ?string $recordTitleAttribute = 'id';

    protected static ?int $navigationSort = 83;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return DeliveryRunForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DeliveryRunsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            StopsRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withCount([
                'stops',
                'stops as delivered_stops_count' => fn (Builder $query) => $query->where('status', DeliveryStopStatus::Delivered),
            ]);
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
        return (auth()->user()?->isLogisticsManager() ?? false) && $record->isPlanned();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDeliveryRuns::route('/'),
            'create' => CreateDeliveryRun::route('/create'),
            'edit' => EditDeliveryRun::route('/{record}/edit'),
        ];
    }
}
