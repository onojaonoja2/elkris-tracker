<?php

namespace Tests\Feature\Filament;

use App\Filament\Resources\SalesRecords\Pages\ListSalesRecords;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminSalesRecordDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function makeSale(User $agent, ProductType $productType, int $quantity = 3): SalesRecord
    {
        return SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'agent_type' => 'community_sales_representative',
            'stock_source' => 'held',
            'status' => 'pending',
            'stock_deducted_at' => now(),
            'total_value' => 3000,
            'products' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 500,
                'quantity' => $quantity,
                'price' => 1000,
            ]],
        ]);
    }

    public function test_admin_can_delete_a_sales_record_from_the_table(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();

        AgentStock::factory()->create([
            'user_id' => $agent->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 500,
            'quantity' => 7,
        ]);

        $sale = $this->makeSale($agent, $productType);

        $this->actingAs($admin);

        Livewire::test(ListSalesRecords::class)
            ->callTableAction('deleteSalesRecord', $sale->id, [
                'reason' => 'Duplicate sales record',
            ])
            ->assertNotified();

        $this->assertDatabaseMissing('sales_records', ['id' => $sale->id]);
        $this->assertSame(10, (int) AgentStock::query()->first()->fresh()->quantity);
    }

    public function test_non_admin_cannot_see_the_sales_record_delete_action(): void
    {
        $manager = User::factory()->manager()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();
        $sale = $this->makeSale($agent, $productType);

        $this->actingAs($manager);

        Livewire::test(ListSalesRecords::class)
            ->assertTableActionHidden('deleteSalesRecord', $sale->id);
    }

    public function test_admin_can_bulk_delete_sales_records(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $productType = ProductType::factory()->create();

        AgentStock::factory()->create([
            'user_id' => $agent->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 500,
            'quantity' => 4,
        ]);

        $sales = collect([
            $this->makeSale($agent, $productType),
            $this->makeSale($agent, $productType),
        ]);

        $this->actingAs($admin);

        Livewire::test(ListSalesRecords::class)
            ->callTableBulkAction('deleteSalesRecords', $sales, [
                'reason' => 'Bulk duplicate cleanup',
            ])
            ->assertNotified();

        foreach ($sales as $sale) {
            $this->assertDatabaseMissing('sales_records', ['id' => $sale->id]);
        }

        $this->assertSame(10, (int) AgentStock::query()->first()->fresh()->quantity);
    }

    public function test_only_admin_has_sales_record_delete_authorization(): void
    {
        $sale = SalesRecord::factory()->approved()->create();

        $this->actingAs(User::factory()->admin()->create());
        $this->assertTrue(SalesRecordResource::canDeleteAny());
        $this->assertTrue(SalesRecordResource::canDeleteRecord($sale));

        $this->actingAs(User::factory()->manager()->create());
        $this->assertFalse(SalesRecordResource::canDeleteAny());
        $this->assertFalse(SalesRecordResource::canDeleteRecord($sale));
    }
}
