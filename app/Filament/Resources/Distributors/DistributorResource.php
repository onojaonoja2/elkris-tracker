<?php

namespace App\Filament\Resources\Distributors;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Distributors\Pages\CreateDistributor;
use App\Filament\Resources\Distributors\Pages\EditDistributor;
use App\Filament\Resources\Distributors\Pages\ListDistributors;
use App\Filament\Resources\Distributors\Schemas\DistributorForm;
use App\Filament\Resources\Distributors\Tables\DistributorsTable;
use App\Models\Distributor;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class DistributorResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = Distributor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $navigationLabel = 'Distributors';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 116;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return DistributorForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DistributorsTable::configure($table);
    }

    public static function canViewAny(): bool
    {
        return static::canManageDistributors();
    }

    public static function canCreate(): bool
    {
        return static::canManageDistributors();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canManageDistributors();
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager']) ?? false;
    }

    public static function canManageDistributors(): bool
    {
        $user = auth()->user();

        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['admin', 'general_manager', 'manager'])
            || $user->isNationalSupervisor();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDistributors::route('/'),
            'create' => CreateDistributor::route('/create'),
            'edit' => EditDistributor::route('/{record}/edit'),
        ];
    }
}
