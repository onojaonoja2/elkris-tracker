<?php

namespace Tests\Feature\Dashboards;

use App\Filament\Pages\AuditorDashboard;
use App\Filament\Widgets\AuditActivityWidget;
use App\Filament\Widgets\ManagerCustomersWidget;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AuditorDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_auditor_root_redirects_to_auditor_dashboard(): void
    {
        $this->actingAs(User::factory()->auditor()->create())
            ->get('/admin')
            ->assertRedirect('/admin/auditor-dashboard');
    }

    public function test_auditor_dashboard_renders_with_audit_activity(): void
    {
        $this->actingAs(User::factory()->auditor()->create());

        $component = Livewire::test(AuditorDashboard::class)->assertOk();

        $widgets = $component->instance()->getWidgets();

        $this->assertContains(AuditActivityWidget::class, $widgets);
        $this->assertNotContains(ManagerCustomersWidget::class, $widgets);
    }

    public function test_auditor_navigation_uses_the_auditor_dashboard_only(): void
    {
        $auditor = User::factory()->auditor()->create();
        $this->actingAs($auditor);

        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);

        $labels = collect($panel->getNavigation())
            ->flatMap(fn ($group) => $group->getItems())
            ->map(fn ($item) => $item->getLabel())
            ->all();

        $this->assertContains('Dashboard', $labels);
        $this->assertNotContains('Accountant Dashboard', $labels);
        $this->assertNotContains('General Accountant Dashboard', $labels);
    }

    public function test_non_auditors_cannot_open_the_auditor_dashboard(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        $this->get('/admin/auditor-dashboard')->assertForbidden();
    }
}
