<?php

namespace App\Filament\Resources\PriceLists;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\PriceLists\Pages\CreatePriceList;
use App\Filament\Resources\PriceLists\Pages\EditPriceList;
use App\Filament\Resources\PriceLists\Pages\ListPriceLists;
use App\Filament\Resources\PriceLists\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\PriceLists\Schemas\PriceListForm;
use App\Filament\Resources\PriceLists\Tables\PriceListsTable;
use App\Models\PriceList;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PriceListResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = PriceList::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Price Lists';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 90;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    public static function form(Schema $schema): Schema
    {
        return PriceListForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PriceListsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
        ];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasAnyRole([
            'admin',
            'general_manager',
            'manager',
            'accountant',
            'general_accountant',
        ]) ?? false;
    }

    public static function canEditAny(): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->hasAnyRole(['admin', 'general_manager', 'manager']) ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPriceLists::route('/'),
            'create' => CreatePriceList::route('/create'),
            'edit' => EditPriceList::route('/{record}/edit'),
        ];
    }
}
