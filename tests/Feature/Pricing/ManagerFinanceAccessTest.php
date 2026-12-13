<?php

namespace Tests\Feature\Pricing;

use App\Filament\Pages\AccountantDashboard;
use App\Filament\Pages\GeneralAccountantDashboard;
use App\Filament\Widgets\AccountantSalesRecordsWidget;
use App\Filament\Widgets\AccountantStatsOverviewWidget;
use App\Filament\Widgets\GeneralAccountantStatsWidget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagerFinanceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_access_both_finance_dashboards(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get('/admin/accountant-dashboard')->assertOk();
        $this->actingAs($manager)->get('/admin/general-accountant-dashboard')->assertOk();
    }

    public function test_accountant_keeps_access_to_the_accountant_dashboard(): void
    {
        $accountant = User::factory()->accountant()->create();

        $this->actingAs($accountant)->get('/admin/accountant-dashboard')->assertOk();
    }

    public function test_sales_cannot_access_finance_dashboards(): void
    {
        $sales = User::factory()->sales()->create();

        $this->actingAs($sales)->get('/admin/accountant-dashboard')->assertForbidden();
        $this->actingAs($sales)->get('/admin/general-accountant-dashboard')->assertForbidden();
    }

    public function test_manager_sees_finance_widgets_and_distinct_navigation_labels(): void
    {
        $manager = User::factory()->manager()->create();
        $this->actingAs($manager);

        $this->assertTrue(AccountantStatsOverviewWidget::canView());
        $this->assertTrue(AccountantSalesRecordsWidget::canView());
        $this->assertTrue(GeneralAccountantStatsWidget::canView());

        $this->assertSame('Accountant Dashboard', AccountantDashboard::getNavigationLabel());
        $this->assertSame('General Accountant Dashboard', GeneralAccountantDashboard::getNavigationLabel());
    }

    public function test_accountant_keeps_the_standard_dashboard_label(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        $this->assertSame('Dashboard', AccountantDashboard::getNavigationLabel());
    }

    public function test_general_accountant_dashboard_link_is_hidden_from_accountants(): void
    {
        $this->actingAs(User::factory()->accountant()->create());
        $this->assertFalse(GeneralAccountantDashboard::shouldRegisterNavigation());

        $this->actingAs(User::factory()->generalAccountant()->create());
        $this->assertTrue(GeneralAccountantDashboard::shouldRegisterNavigation());

        $this->actingAs(User::factory()->manager()->create());
        $this->assertTrue(GeneralAccountantDashboard::shouldRegisterNavigation());
    }

    public function test_manager_can_open_price_lists(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get('/admin/price-lists')->assertOk();
    }
}
