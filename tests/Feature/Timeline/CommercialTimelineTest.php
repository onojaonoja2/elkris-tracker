<?php

namespace Tests\Feature\Timeline;

use App\Filament\Widgets\CommercialActivityWidget;
use App\Models\Order;
use App\Models\User;
use App\Services\CommercialActivityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CommercialTimelineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['audit.console' => true]);
    }

    public function test_the_service_only_returns_commercial_audits(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $order = Order::factory()->create(['total_price' => 1200]);
        $order->update(['status' => 'dispatched']);

        $audits = CommercialActivityService::query()->latest('id')->get();

        $this->assertNotEmpty($audits);
        $this->assertTrue($audits->every(
            fn ($audit): bool => array_key_exists($audit->auditable_type, CommercialActivityService::MODELS)
        ));

        $updated = $audits->firstWhere('event', 'updated');

        $this->assertNotNull($updated);
        $this->assertStringContainsString('Status', CommercialActivityService::summary($updated));
        $this->assertStringContainsString('Dispatched', CommercialActivityService::summary($updated));
    }

    public function test_the_summary_describes_created_records(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Order::factory()->create(['total_price' => 900]);

        $created = CommercialActivityService::query()->where('event', 'created')->latest('id')->firstOrFail();

        $this->assertStringContainsString('Total Price', CommercialActivityService::summary($created));
        $this->assertSame('Order', CommercialActivityService::modelLabel($created->auditable_type));
    }

    public function test_management_and_finance_can_view_the_timeline_page(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get('/admin/commercial-timeline')
            ->assertOk();

        $this->actingAs(User::factory()->accountant()->create())
            ->get('/admin/commercial-timeline')
            ->assertOk();

        $this->actingAs(User::factory()->supervisor()->create())
            ->get('/admin/commercial-timeline')
            ->assertOk();
    }

    public function test_sales_users_cannot_view_the_timeline_page(): void
    {
        $this->actingAs(User::factory()->sales()->create())
            ->get('/admin/commercial-timeline')
            ->assertForbidden();
    }

    public function test_the_timeline_widget_renders_for_management(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Order::factory()->create();

        Livewire::test(CommercialActivityWidget::class)->assertSuccessful();
    }
}
