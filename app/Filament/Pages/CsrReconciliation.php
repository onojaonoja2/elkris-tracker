<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Widgets\CsrReconciliationWidget;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class CsrReconciliation extends BaseDashboard
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/csr-reconciliation';

    protected static ?string $slug = 'csr-reconciliation';

    protected static ?string $title = 'CSR Reconciliation';

    protected static ?string $navigationLabel = 'CSR Reconciliation';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static ?int $navigationSort = 96;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'supervisor',
    ];

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->canViewCsrReconciliation();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->canViewCsrReconciliation();
    }

    public function getWidgets(): array
    {
        return [
            CsrReconciliationWidget::class,
        ];
    }
}
