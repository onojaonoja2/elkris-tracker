<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ImportCustomers;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Customers\Schemas\CustomerForm;
use App\Filament\Resources\Customers\Tables\CustomersTable;
use App\Models\Customer;
use App\Support\AccountantScope;
use BackedEnum;
use EslamRedaDiv\FilamentCopilot\Contracts\CopilotResource;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class CustomerResource extends Resource implements CopilotResource
{
    use HasRoleBasedNavigationGroup;

    protected static array $navigationRoles = ['admin', 'manager', 'supervisor', 'lead', 'rep', 'merchandiser'];

    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'Customers';

    public static function canCreate(): bool
    {
        return ! auth()->user()->hasAnyRole(['sales', 'supervisor', 'accountant', 'warehouse_manager', 'general_accountant', 'auditor']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! auth()->user()->hasAnyRole(['manager', 'admin', 'sales', 'general_manager']);
    }

    public static function form(Schema $schema): Schema
    {
        return CustomerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            OrdersRelationManager::class,
        ];
    }

    protected static function getViewRelations(): array
    {
        return [
            'orders' => [
                'label' => 'Orders',
                'columns' => ['id', 'status', 'total_price', 'created_at'],
            ],
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'edit' => EditCustomer::route('/{record}/edit'),
            'import' => ImportCustomers::route('/import'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['admin', 'manager', 'accountant', 'general_manager', 'general_accountant', 'auditor'])) {
            $query = parent::getEloquentQuery();

            if ($user->hasRole('accountant')) {
                $query = AccountantScope::for($user)->applyToCustomers($query);
            }

            return $query;
        }

        // Sales personnel see customers whose orders are pending or dispatched delivery
        if ($user->hasRole('sales')) {
            return parent::getEloquentQuery()
                ->whereHas('orders', fn ($q) => $q->whereIn('status', ['pending', 'dispatched']));
        }

        return parent::getEloquentQuery()->visibleTo($user);
    }

    public static function copilotResourceDescription(): ?string
    {
        return 'Manages user accounts including names, emails, roles, and permissions.';
    }

    public static function copilotTools(): array
    {
        return [
            // new \App\Filament\Resources\Customers\CustomerResource\CopilotTools\ListCustomersTool(),
            // new \App\Filament\Resources\Customers\CustomerResource\CopilotTools\SearchCustomersTool(),
            // new \App\Filament\Resources\Customers\CustomerResource\CopilotTools\CreateCustomerTool(),
            // new \App\Filament\Resources\Customers\CustomerResource\CopilotTools\ViewCustomerTool(),
            // new \App\Filament\Resources\Customers\CustomerResource\CopilotTools\EditCustomerTool(),
            // new \App\Filament\Resources\Customers\CustomerResource\CopilotTools\DeleteCustomerTool(),
        ];
    }
}
