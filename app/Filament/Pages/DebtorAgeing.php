<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Widgets\DebtorAgeingWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class DebtorAgeing extends BaseDashboard
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/debtor-ageing';

    protected static ?string $slug = 'debtor-ageing';

    protected static ?string $title = 'Debtor Ageing';

    protected static ?string $navigationLabel = 'Debtor Ageing';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentChartBar;

    protected static ?int $navigationSort = 95;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check()
            && auth()->user()->canAccessFinance()
            && ! auth()->user()->hasRole('supervisor');
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->canAccessFinance();
    }

    public function getWidgets(): array
    {
        return [
            DebtorAgeingWidget::class,
        ];
    }
}
