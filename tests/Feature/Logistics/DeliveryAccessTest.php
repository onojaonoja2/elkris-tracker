<?php

namespace Tests\Feature\Logistics;

use App\Enums\DeliveryRunStatus;
use App\Filament\Resources\DeliveryRuns\Pages\ListDeliveryRuns;
use App\Models\DeliveryRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DeliveryAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_logistics_roles_can_access_the_board_and_resources(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($manager)->get('/admin/delivery-board')->assertOk();
        $this->actingAs($manager)->get('/admin/delivery-runs')->assertOk();
        $this->actingAs($manager)->get('/admin/delivery-runs/create')->assertOk();
        $this->actingAs($manager)->get('/admin/drivers')->assertOk();
        $this->actingAs($manager)->get('/admin/vehicles')->assertOk();
        $this->actingAs($manager)->get('/admin/delivery-routes')->assertOk();

        $this->actingAs($supervisor)->get('/admin/delivery-board')->assertOk();
    }

    public function test_sales_cannot_access_the_logistics_pages(): void
    {
        $sales = User::factory()->sales()->create();

        $this->actingAs($sales)->get('/admin/delivery-board')->assertForbidden();
        $this->actingAs($sales)->get('/admin/delivery-runs')->assertForbidden();
        $this->actingAs($sales)->get('/admin/drivers')->assertForbidden();
        $this->actingAs($sales)->get('/admin/vehicles')->assertForbidden();
        $this->actingAs($sales)->get('/admin/delivery-routes')->assertForbidden();
    }

    public function test_completed_runs_open_in_a_read_only_edit_page(): void
    {
        $manager = User::factory()->manager()->create();
        $run = DeliveryRun::factory()->create([
            'status' => DeliveryRunStatus::Completed,
            'completed_at' => now(),
        ]);

        $this->actingAs($manager)
            ->get("/admin/delivery-runs/{$run->id}/edit")
            ->assertOk();
    }

    public function test_delivery_runs_can_be_dispatched_from_the_table(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $run = DeliveryRun::factory()->create(['created_by' => $manager->id]);

        $this->actingAs($manager);

        Livewire::test(ListDeliveryRuns::class)
            ->callTableAction('dispatch', $run->id)
            ->assertNotified();

        $this->assertSame(DeliveryRunStatus::Dispatched, $run->fresh()->status);
    }
}
