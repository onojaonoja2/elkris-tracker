<?php

namespace Tests\Feature\Reporting;

use App\Filament\Pages\ExecutiveDashboard;
use App\Models\User;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExecutiveDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_executive_users_can_open_the_dashboard(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);

        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/executive-dashboard')
            ->assertOk();

        $this->actingAs(User::factory()->generalManager()->create())
            ->get('/admin/executive-dashboard')
            ->assertOk();

        $this->actingAs(User::factory()->manager()->create())
            ->get('/admin/executive-dashboard')
            ->assertOk();
    }

    public function test_scheduled_report_screens_are_accessible(): void
    {
        $this->actingAs(User::factory()->manager()->create());

        $this->get('/admin/report-subscriptions')->assertOk();
        $this->get('/admin/report-subscriptions/create')->assertOk();
    }

    public function test_non_executive_users_cannot_open_the_dashboard(): void
    {
        $this->actingAs(User::factory()->sales()->create())
            ->get('/admin/executive-dashboard')
            ->assertForbidden();
    }

    public function test_the_dashboard_can_drill_into_each_module(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actingAs(User::factory()->admin()->create());

        $page = Livewire::test(ExecutiveDashboard::class)->assertOk();

        foreach (['sales', 'orders', 'finance', 'procurement', 'inventory', 'logistics', 'production', 'payroll', 'assets', 'overview'] as $tab) {
            $page->call('setTab', $tab)->assertSet('tab', $tab);
        }
    }
}
