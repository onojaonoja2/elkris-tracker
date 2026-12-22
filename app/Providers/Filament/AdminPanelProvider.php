<?php

namespace App\Providers\Filament;

use App\Filament\Helpers\NavigationHelper;
use App\Filament\Http\Middleware\Authenticate;
use App\Filament\Pages\AccountantDashboard;
use App\Filament\Pages\AddAgent;
use App\Filament\Pages\AdminCustomerSearch;
use App\Filament\Pages\AgentDashboard;
use App\Filament\Pages\AuditorDashboard;
use App\Filament\Pages\CsrDashboard;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\FieldAgentDashboard;
use App\Filament\Pages\GeneralAccountantDashboard;
use App\Filament\Pages\GeneralManagerDashboard;
use App\Filament\Pages\HrDashboard;
use App\Filament\Pages\InvoiceSettings;
use App\Filament\Pages\LeadDashboard;
use App\Filament\Pages\ManagerDashboard;
use App\Filament\Pages\MerchandiserDashboard;
use App\Filament\Pages\OrderSettings;
use App\Filament\Pages\ProductionDashboard;
use App\Filament\Pages\Profile;
use App\Filament\Pages\RepDashboard;
use App\Filament\Pages\SalesCommand;
use App\Filament\Pages\SalesOperationsDashboard;
use App\Filament\Pages\SalesOrdersDashboard;
use App\Filament\Pages\SalesRegionMapping;
use App\Filament\Pages\SupervisorDashboard;
use App\Filament\Pages\SystemMaintenance;
use App\Filament\Pages\WarehouseManagerDashboard;
use App\Filament\Widgets\NotificationBellWidget;
use EslamRedaDiv\FilamentCopilot\FilamentCopilotPlugin;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->unsavedChangesAlerts()
            ->databaseTransactions()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->profile(Profile::class)
            ->favicon(asset('favicon.svg'))
            ->colors([
                'primary' => Color::Cyan,
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
                AddAgent::class,
                AdminCustomerSearch::class,
                AgentDashboard::class,
                CsrDashboard::class,
                ManagerDashboard::class,
                MerchandiserDashboard::class,
                SupervisorDashboard::class,
                LeadDashboard::class,
                RepDashboard::class,
                FieldAgentDashboard::class,
                SalesCommand::class,
                SalesOperationsDashboard::class,
                SalesRegionMapping::class,
                SalesOrdersDashboard::class,
                WarehouseManagerDashboard::class,
                AccountantDashboard::class,
                GeneralAccountantDashboard::class,
                AuditorDashboard::class,
                GeneralManagerDashboard::class,
                HrDashboard::class,
                ProductionDashboard::class,
                SystemMaintenance::class,
                OrderSettings::class,
                InvoiceSettings::class,
            ])
            ->homeUrl(fn () => auth()->user()
                ? NavigationHelper::getDashboardUrl(auth()->user())
                : url('/admin'))
            ->widgets([
                AccountWidget::class,
                NotificationBellWidget::class,
                // FilamentInfoWidget::class,
            ])
            ->maxContentWidth(Width::Full)
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                FilamentCopilotPlugin::make(),
            ])
            ->renderHook(PanelsRenderHook::STYLES_AFTER, function (): string {
                return <<<'HTML'
                    <style>
                        .fi-header-actions-ctn {
                            flex-wrap: wrap;
                            flex-shrink: 1;
                            min-width: 0;
                        }
                    </style>
                    HTML;
            });
    }
}
