<?php

namespace Tests\Feature\Logistics;

use App\Enums\DeliveryRunStatus;
use App\Enums\DeliveryStopStatus;
use App\Enums\OrderStatus;
use App\Filament\Resources\DeliveryRuns\Pages\EditDeliveryRun;
use App\Filament\Resources\DeliveryRuns\RelationManagers\StopsRelationManager;
use App\Models\DeliveryRun;
use App\Models\Order;
use App\Models\User;
use App\Services\DeliveryRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class StopsRelationManagerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_adds_an_order_stop_from_the_relation_manager(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $run = DeliveryRun::factory()->create(['created_by' => $manager->id]);
        $order = Order::factory()->create(['status' => OrderStatus::Pending]);

        $this->actingAs($manager);

        Livewire::test(StopsRelationManager::class, [
            'ownerRecord' => $run,
            'pageClass' => EditDeliveryRun::class,
        ])
            ->callTableAction('addOrderStop', data: [
                'order_id' => $order->id,
            ])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('delivery_stops', [
            'delivery_run_id' => $run->id,
            'deliverable_type' => Order::class,
            'deliverable_id' => $order->id,
        ]);
    }

    public function test_it_renders_stops_and_captures_proof_of_delivery(): void
    {
        Storage::fake('s3');

        $manager = User::factory()->warehouseManager()->create();
        $run = DeliveryRun::factory()->create(['created_by' => $manager->id]);
        $stop = DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );
        DeliveryRunService::dispatch($run);

        $this->actingAs($manager);

        Livewire::test(StopsRelationManager::class, [
            'ownerRecord' => $run,
            'pageClass' => EditDeliveryRun::class,
        ])
            ->assertCanSeeTableRecords([$stop])
            ->callTableAction('capturePod', $stop->id, data: [
                'file_path' => UploadedFile::fake()->image('pod.jpg'),
                'received_by_name' => 'Receiver Name',
                'notes' => 'Delivered in good condition',
            ])
            ->assertHasNoTableActionErrors();

        $stop->refresh();

        $this->assertSame(DeliveryStopStatus::Delivered, $stop->status);
        $this->assertSame('Receiver Name', $stop->recipient_name);
        $this->assertNotNull($stop->proofOfDelivery);
        $this->assertSame(DeliveryRunStatus::Completed, $run->fresh()->status);
    }

    public function test_it_marks_a_stop_failed(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $run = DeliveryRun::factory()->create(['created_by' => $manager->id]);
        $stop = DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );
        DeliveryRunService::dispatch($run);

        $this->actingAs($manager);

        Livewire::test(StopsRelationManager::class, [
            'ownerRecord' => $run,
            'pageClass' => EditDeliveryRun::class,
        ])
            ->callTableAction('markFailed', $stop->id, data: [
                'reason' => 'Recipient unavailable',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(DeliveryStopStatus::Failed, $stop->fresh()->status);
    }
}
