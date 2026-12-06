<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\DeliveryRuns\DeliveryRunResource;
use App\Filament\Widgets\DeliveryRunStatsWidget;
use App\Filament\Widgets\DeliveryRunsWidget;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

class DeliveryBoard extends BaseDashboard
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/delivery-board';

    protected static ?string $slug = 'delivery-board';

    protected static ?string $title = 'Delivery Board';

    protected static ?string $navigationLabel = 'Delivery Board';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static ?int $navigationSort = 84;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'warehouse_manager',
        'supervisor',
    ];

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->isLogisticsManager();
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->isLogisticsManager();
    }

    public function getHeaderWidgets(): array
    {
        return [
            DeliveryRunStatsWidget::class,
        ];
    }

    public function getWidgets(): array
    {
        return [
            DeliveryRunsWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newDeliveryRun')
                ->label('New Delivery Run')
                ->icon('heroicon-o-plus')
                ->url(fn (): string => DeliveryRunResource::getUrl('create')),
        ];
    }
}
