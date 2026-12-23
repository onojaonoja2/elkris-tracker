<?php

namespace Tests\Feature\Dashboards;

use App\Filament\Widgets\CsrOverviewWidget;
use App\Filament\Widgets\NotificationBellWidget;
use App\Filament\Widgets\OrderStatsWidget;
use App\Filament\Widgets\RepAssignedCsrOrdersWidget;
use App\Filament\Widgets\RepOrderAssignmentWidget;
use App\Filament\Widgets\RepPendingAssignmentsWidget;
use App\Filament\Widgets\RepPortfolioWidget;
use App\Filament\Widgets\RepStatsWidget;
use App\Filament\Widgets\UpcomingFollowUps;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RepDashboardWidgetAccessTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<int, class-string>
     */
    private function repDashboardWidgets(): array
    {
        return [
            RepStatsWidget::class,
            OrderStatsWidget::class,
            RepOrderAssignmentWidget::class,
            RepAssignedCsrOrdersWidget::class,
            RepPendingAssignmentsWidget::class,
            RepPortfolioWidget::class,
            CsrOverviewWidget::class,
            UpcomingFollowUps::class,
            NotificationBellWidget::class,
        ];
    }

    public function test_rep_dashboard_widgets_return_false_for_guests_without_throwing(): void
    {
        foreach ($this->repDashboardWidgets() as $widget) {
            $this->assertFalse($widget::canView(), "{$widget}::canView() should be false for guests.");
        }
    }

    public function test_rep_dashboard_widgets_are_visible_for_rep(): void
    {
        $rep = User::factory()->rep()->create();
        $this->actingAs($rep);

        foreach ($this->repDashboardWidgets() as $widget) {
            $this->assertTrue($widget::canView(), "{$widget}::canView() should be true for rep.");
        }
    }

    public function test_rep_dashboard_loads_for_rep(): void
    {
        $rep = User::factory()->rep()->create();

        $this->actingAs($rep)
            ->get('/admin/rep-dashboard')
            ->assertOk();
    }

    public function test_widget_hydration_returns_forbidden_when_session_is_unauthenticated(): void
    {
        $rep = User::factory()->rep()->create();

        $component = Livewire::actingAs($rep)->test(RepStatsWidget::class);

        auth()->logout();

        $component->call('$refresh')->assertForbidden();
    }
}
