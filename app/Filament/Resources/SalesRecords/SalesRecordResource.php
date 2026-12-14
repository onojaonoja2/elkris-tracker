<?php

namespace App\Filament\Resources\SalesRecords;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\SalesRecords\Pages\CreateSalesRecord;
use App\Filament\Resources\SalesRecords\Pages\EditSalesRecord;
use App\Filament\Resources\SalesRecords\Pages\ListSalesRecords;
use App\Filament\Resources\SalesRecords\Schemas\SalesRecordForm;
use App\Filament\Resources\SalesRecords\Tables\SalesRecordsTable;
use App\Filament\Traits\HasViewModal;
use App\Models\SalesRecord;
use App\Support\AccountantScope;
use App\Support\SalesScope;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalesRecordResource extends Resource
{
    use HasRoleBasedNavigationGroup, HasViewModal;

    protected static ?string $model = SalesRecord::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static array $navigationRoles = ['admin', 'manager', 'supervisor', 'regional_manager', 'area_sales_manager', 'accountant', 'general_accountant', 'auditor', 'merchandiser'];

    protected static bool $shouldRegisterNavigation = true;

    public static function form(Schema $schema): Schema
    {
        return SalesRecordForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SalesRecordsTable::configure($table);
    }

    protected static function getViewRelations(): array
    {
        return [];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()->hasAnyRole([
            'open_market', 'retail_market', 'community_sales_representative', 'merchandiser',
            'supervisor', 'regional_manager', 'area_sales_manager', 'accountant', 'admin', 'manager',
            'auditor',
        ]);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->hasAnyRole([
            'open_market',
            'retail_market',
            'community_sales_representative',
            'merchandiser',
            'area_sales_manager',
            'regional_manager',
            'admin',
        ]);
    }

    public static function canEditAny(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public static function canEditRecord(SalesRecord $record): bool
    {
        return ! $record->isLocked() && self::canEditAny();
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public static function canDeleteRecord(SalesRecord $record): bool
    {
        return self::canDeleteAny();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (auth()->user()->hasAnyRole(['open_market', 'retail_market', 'community_sales_representative', 'merchandiser'])) {
            $query->where('agent_id', $user->id);
        }

        if ($user->hasRole('accountant')) {
            $query = AccountantScope::for($user)->applyToSalesRecords($query);
        }

        if ($user->isRegionalManager() || $user->isAreaSalesManager() || $user->hasRole('supervisor')) {
            $query = SalesScope::for($user)->applyToSalesRecords($query);
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSalesRecords::route('/'),
            'create' => CreateSalesRecord::route('/create'),
            'edit' => EditSalesRecord::route('/{record}/edit'),
        ];
    }
}
