<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Widgets\CommercialActivityWidget;
use App\Services\CommercialActivityService;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class CommercialTimeline extends BaseDashboard
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/commercial-timeline';

    protected static ?string $slug = 'commercial-timeline';

    protected static ?string $title = 'Commercial Timeline';

    protected static ?string $navigationLabel = 'Commercial Timeline';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?int $navigationSort = 97;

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
        return auth()->check()
            && auth()->user()->hasAnyRole(array_keys(CommercialActivityService::viewerRoles()));
    }

    public static function canAccess(): bool
    {
        return auth()->check()
            && auth()->user()->hasAnyRole(array_keys(CommercialActivityService::viewerRoles()));
    }

    public function getWidgets(): array
    {
        return [
            CommercialActivityWidget::class,
        ];
    }
}
