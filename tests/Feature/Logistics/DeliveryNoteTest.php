<?php

namespace Tests\Feature\Logistics;

use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Filament\Resources\DeliveryRuns\Pages\ListDeliveryRuns;
use App\Models\DeliveryRun;
use App\Models\Order;
use App\Models\StockTransfer;
use App\Models\User;
use App\Services\DeliveryRunService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DeliveryNoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_delivery_note_action_streams_a_pdf_from_the_delivery_runs_table(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $run = DeliveryRun::factory()->create();

        $this->actingAs($manager);

        Livewire::test(ListDeliveryRuns::class)
            ->callTableAction('deliveryNote', $run->id)
            ->assertFileDownloaded("delivery-note-{$run->id}.pdf", null, 'application/pdf');
    }

    public function test_it_renders_a_delivery_note_for_order_and_transfer_stops(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $run = DeliveryRun::factory()->create(['created_by' => $manager->id]);

        DeliveryRunService::addOrderStop(
            $run,
            Order::factory()->create(['status' => OrderStatus::Pending])->id,
        );

        DeliveryRunService::addStockTransferStop(
            $run,
            StockTransfer::factory()->create(['status' => StockTransferStatus::Approved])->id,
        );

        $pdf = Pdf::loadView('pdf.delivery-note', [
            'run' => $run->load([
                'driver',
                'vehicle',
                'deliveryRoute',
                'stops.deliverable',
                'stops.proofOfDelivery',
            ]),
        ])->output();

        $this->assertStringStartsWith('%PDF', $pdf);
    }
}
