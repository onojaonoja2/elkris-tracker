<?php

namespace App\Filament\Resources\Users;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Filament\Traits\HasViewModal;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UserResource extends Resource
{
    use HasRoleBasedNavigationGroup, HasViewModal;

    protected static ?string $navigationRole = 'admin';

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'Users';

    public static function canViewAny(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'supervisor', 'general_manager', 'general_accountant', 'accountant', 'auditor', 'manager', 'regional_manager', 'area_sales_manager']);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        $salesRoles = ['regional_manager', 'area_sales_manager', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'];

        if ($user->hasAnyRole(['admin', 'general_manager'])) {
            return $query;
        }

        if ($user->isRegionalManager()) {
            $regionId = $user->currentSalesRegionId();

            return $query->where(function (Builder $query) use ($user, $regionId): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('role', 'area_sales_manager')
                        ->where('regional_manager_id', $user->id);
                })->orWhere(function (Builder $query) use ($regionId): void {
                    $query->whereIn('role', ['community_sales_representative', 'merchandiser'])
                        ->when($regionId, fn (Builder $query) => $query->whereHas(
                            'state',
                            fn (Builder $query) => $query->where('sales_region_id', $regionId),
                        ));
                });
            });
        }

        if ($user->isAreaSalesManager()) {
            return $query->where(function (Builder $query) use ($user): void {
                $query->where(function (Builder $query) use ($user): void {
                    $query->where('role', 'community_sales_representative')
                        ->where('area_sales_manager_id', $user->id);
                })->orWhere(function (Builder $query) use ($user): void {
                    $query->where('role', 'merchandiser')
                        ->whereIn('state_id', $user->assignedStates()->pluck('states.id'));
                });
            });
        }

        if ($user->isStateSupervisor()) {
            return $query->whereIn('role', ['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'])
                ->where('state_id', $user->state_id);
        }

        if ($user->hasRole('general_accountant')) {
            return $query->whereIn('role', array_merge($salesRoles, ['accountant', 'warehouse_manager']));
        }

        if ($user->isSalesMaster()) {
            if ($user->hasRole('accountant')) {
                return $query->whereIn('role', $salesRoles);
            }

            return $query->whereIn('role', array_merge($salesRoles, ['field_agent']));
        }

        if ($user->hasRole('supervisor')) {
            return $query->whereIn('role', ['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market']);
        }

        if ($user->hasRole('auditor')) {
            return $query->whereIn('role', ['accountant', 'warehouse_manager']);
        }

        if ($user->hasRole('lead')) {
            $query->where('lead_id', $user->id);
        }

        return $query;
    }

    public static function canCreate(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'supervisor', 'general_manager', 'general_accountant', 'accountant', 'auditor', 'manager', 'regional_manager', 'area_sales_manager']);
    }

    public static function canEditAny(): bool
    {
        return static::canCreate();
    }

    public static function canEditRecord($record): bool
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['admin', 'general_manager'])) {
            return true;
        }

        if ($user->isRegionalManager()) {
            if ($record->role === 'area_sales_manager') {
                return (int) $record->regional_manager_id === (int) $user->id;
            }

            if (in_array($record->role, ['community_sales_representative', 'merchandiser'], true)) {
                $regionId = $user->currentSalesRegionId();

                return $record->state?->sales_region_id !== null
                    && $regionId !== null
                    && (int) $record->state->sales_region_id === (int) $regionId;
            }

            return false;
        }

        if ($user->isAreaSalesManager()) {
            if ($record->role === 'community_sales_representative') {
                return (int) $record->area_sales_manager_id === (int) $user->id;
            }

            if ($record->role === 'merchandiser') {
                return $record->state_id !== null
                    && $user->assignedStates()->whereKey($record->state_id)->exists();
            }

            return false;
        }

        if ($user->isStateSupervisor()) {
            return in_array($record->role, ['community_sales_representative', 'merchandiser'], true)
                && (int) $record->state_id === (int) $user->state_id;
        }

        if ($user->isSalesMaster()) {
            return in_array($record->role, ['regional_manager', 'area_sales_manager', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'], true);
        }

        return static::currentUserMayManageRole($record->role);
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'general_manager'], true);
    }

    public static function canDeleteRecord($record): bool
    {
        // Deletion is restricted to admin/general_manager AND only for roles they can manage.
        return static::canDeleteAny() && static::currentUserMayManageRole($record->role);
    }

    /**
     * Mirrors getEloquentQuery(): whether the current user is permitted to
     * manage users of the target role. Used by canEditRecord/canDeleteRecord.
     */
    protected static function currentUserMayManageRole(string $targetRole): bool
    {
        $role = auth()->user()->getPrimaryRole();

        return match ($role) {
            'admin', 'general_manager' => true,
            'regional_manager' => in_array($targetRole, ['area_sales_manager', 'community_sales_representative', 'merchandiser'], true),
            'area_sales_manager' => in_array($targetRole, ['community_sales_representative', 'merchandiser'], true),
            'supervisor' => in_array($targetRole, ['field_agent', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'], true),
            'manager', 'accountant', 'general_accountant' => in_array($targetRole, ['regional_manager', 'area_sales_manager', 'community_sales_representative', 'merchandiser', 'open_market', 'retail_market'], true),
            'auditor' => in_array($targetRole, ['accountant', 'warehouse_manager'], true),
            default => false,
        };
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    protected static function getViewRelations(): array
    {
        return [
            'agentStocks' => [
                'label' => 'Agent Stocks',
                'columns' => ['product_name', 'grammage', 'quantity'],
            ],
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
