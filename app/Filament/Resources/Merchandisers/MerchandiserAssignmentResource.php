<?php

namespace App\Filament\Resources\Merchandisers;

use App\Enums\UserRole;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Merchandisers\Pages\ListMerchandiserAssignments;
use App\Filament\Resources\Merchandisers\Tables\MerchandiserAssignmentsTable;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MerchandiserAssignmentResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = User::class;

    protected static ?string $slug = 'assign-merchandiser';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $navigationLabel = 'Assign Merchandiser';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 115;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'supervisor',
        'regional_manager',
        'area_sales_manager',
        'lead',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema;
    }

    public static function table(Table $table): Table
    {
        return MerchandiserAssignmentsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->where('role', UserRole::Merchandiser->value)
            ->with(['state', 'lga', 'distributor', 'merchandiserTeamLead']);

        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->hasAnyRole(['admin', 'general_manager', 'manager']) || $user->isNationalSupervisor()) {
            return $query;
        }

        if ($user->isRegionalManager()) {
            return $query->whereHas('state', fn (Builder $query) => $query->where('sales_region_id', $user->sales_region_id));
        }

        if ($user->isAreaSalesManager()) {
            return $query->whereIn('state_id', $user->assignedStates()->pluck('states.id'));
        }

        if ($user->isStateSupervisor()) {
            return $query->where('state_id', $user->state_id);
        }

        if ($user->hasRole('lead')) {
            return $query->where(function (Builder $query) use ($user): void {
                $query->where('merchandiser_team_lead_id', $user->id)
                    ->orWhere(function (Builder $query) use ($user): void {
                        $query->whereNull('distributor_id')
                            ->whereNull('merchandiser_team_lead_id')
                            ->when($user->state_id, fn (Builder $query) => $query->where('state_id', $user->state_id));
                    });
            });
        }

        return $query->whereRaw('1 = 0');
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user?->hasAnyRole(static::$navigationRoles) ?? false;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMerchandiserAssignments::route('/'),
        ];
    }
}
