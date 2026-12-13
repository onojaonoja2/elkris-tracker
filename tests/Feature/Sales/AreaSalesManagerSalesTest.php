<?php

namespace Tests\Feature\Sales;

use App\Enums\StockTransferStatus;
use App\Filament\Pages\SalesOperationsDashboard;
use App\Filament\Resources\SalesRecords\Pages\CreateSalesRecord;
use App\Filament\Resources\SalesRecords\Pages\ListSalesRecords;
use App\Filament\Widgets\CsrPendingDispatchesWidget;
use App\Filament\Widgets\SupervisorSalesRecordsWidget;
use App\Filament\Widgets\SupervisorStockCountApprovalWidget;
use App\Models\AgentStock;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesRecordService;
use App\Services\StockTransferService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AreaSalesManagerSalesTest extends TestCase
{
    use RefreshDatabase;

    private User $asm;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');

        $this->asm = User::factory()->areaSalesManager()->create();
        $this->productType = ProductType::factory()->create([
            'name' => 'ASM Test Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
    }

    public function test_asm_can_create_a_sale_from_stock_at_hand(): void
    {
        AgentStock::factory()->create([
            'user_id' => $this->asm->id,
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $this->actingAs($this->asm);

        Livewire::test(CreateSalesRecord::class)
            ->fillForm([
                'stock_source' => 'held',
                'is_credit' => false,
                'customer_name' => 'ASM Customer',
                'customer_phone' => '08012345678',
                'products' => [[
                    'product_name' => $this->productType->name,
                    'grammage' => '100',
                    'cartons' => 0,
                    'pieces' => 3,
                    'quantity' => 3,
                    'price' => 1000,
                ]],
                'total_value' => 3000,
                'receipt_path' => UploadedFile::fake()->image('receipt.png'),
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $record = SalesRecord::query()->where('agent_id', $this->asm->id)->firstOrFail();

        $this->assertSame('area_sales_manager', $record->agent_type);
        $this->assertSame('held', $record->stock_source);
        $this->assertSame($this->asm->id, $record->area_sales_manager_id);
        $this->assertSame(7, (int) AgentStock::query()->where('user_id', $this->asm->id)->sum('quantity'));
    }

    public function test_asm_warehouse_sale_waits_for_supervisor_then_accountant(): void
    {
        $warehouse = Warehouse::factory()->create();
        Inventory::factory()->create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 20,
        ]);

        $supervisor = User::factory()->supervisor()->create();
        $accountant = User::factory()->accountant()->create();

        $this->actingAs($this->asm);

        $record = SalesRecordService::submitSale([
            'stock_source' => 'warehouse',
            'warehouse_id' => $warehouse->id,
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 5,
                'price' => 1000,
            ]],
            'total_value' => 5000,
            'is_credit' => false,
        ], $this->asm->id);

        $this->assertSame('pending', $record->status);

        try {
            SalesRecordService::approve($record, [], $accountant->id);
            $this->fail('The accountant should not approve an ASM sale before supervisor approval.');
        } catch (ValidationException) {
            $this->assertSame('pending', $record->fresh()->status);
        }

        SalesRecordService::supervisorApprove($record->fresh(), null, $supervisor->id);
        SalesRecordService::approve($record->fresh(), [], $accountant->id);

        $this->assertSame('approved', $record->fresh()->status);
        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $this->asm->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 5,
        ]);
    }

    public function test_asm_sees_their_own_sales_records(): void
    {
        $record = SalesRecord::factory()->create([
            'agent_id' => $this->asm->id,
            'agent_type' => 'area_sales_manager',
            'area_sales_manager_id' => $this->asm->id,
        ]);

        $this->actingAs($this->asm);

        Livewire::test(ListSalesRecords::class)
            ->assertCanSeeTableRecords([$record]);
    }

    public function test_asm_cannot_approve_their_own_sale(): void
    {
        $record = SalesRecord::factory()->create([
            'agent_id' => $this->asm->id,
            'agent_type' => 'area_sales_manager',
            'status' => 'pending',
            'supervisor_verified_at' => null,
        ]);

        $this->expectException(ValidationException::class);

        SalesRecordService::supervisorApprove($record, null, $this->asm->id);
    }

    public function test_asm_dashboard_exposes_sales_toolkit_actions(): void
    {
        $this->actingAs($this->asm);

        Livewire::test(SalesOperationsDashboard::class)
            ->assertActionVisible('newSale')
            ->assertActionVisible('newCustomer')
            ->assertActionVisible('requestStock');
    }

    public function test_supervisor_can_see_and_approve_an_asm_sale(): void
    {
        $record = SalesRecord::factory()->create([
            'agent_id' => $this->asm->id,
            'agent_type' => 'area_sales_manager',
            'status' => 'pending',
            'supervisor_verified_at' => null,
            'created_at' => now(),
        ]);

        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(SupervisorSalesRecordsWidget::class)
            ->assertCanSeeTableRecords([$record])
            ->assertTableActionVisible('supervisorApprove', $record->id);
    }

    public function test_asm_stock_count_reaches_supervisor_approval(): void
    {
        $stockCount = StockCount::create([
            'user_id' => $this->asm->id,
            'is_additional_count' => false,
            'status' => 'pending',
        ]);
        $stockCount->items()->create([
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 100,
            'quantity' => 5,
        ]);

        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(SupervisorStockCountApprovalWidget::class)
            ->assertCanSeeTableRecords([$stockCount]);
    }

    public function test_asm_direct_mini_warehouse_sale_uses_supervisor_then_accountant_without_allocating_again(): void
    {
        $warehouse = Warehouse::factory()->create([
            'type' => 'mini',
            'manager_id' => $this->asm->id,
        ]);
        Inventory::factory()->create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $supervisor = User::factory()->supervisor()->create();
        $accountant = User::factory()->accountant()->create();

        $this->actingAs($this->asm);

        $record = SalesRecordService::submitWarehouseDirectSale([
            'warehouse_id' => $warehouse->id,
            'products' => [[
                'product_name' => $this->productType->name,
                'grammage' => 100,
                'quantity' => 3,
                'price' => 1000,
                'carton_price' => null,
            ]],
            'total_value' => 3000,
        ], $this->asm->id);

        SalesRecordService::supervisorApprove($record, null, $supervisor->id);
        SalesRecordService::approve($record->fresh(), [], $accountant->id);

        $this->assertSame('approved', $record->fresh()->status);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 7,
        ]);
        $this->assertDatabaseMissing('stock_transfers', ['sales_record_id' => $record->id]);
    }

    public function test_asm_can_see_and_receive_pending_dispatches(): void
    {
        $warehouse = Warehouse::factory()->create();
        $transfer = StockTransfer::create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $this->asm->id,
            'requested_by' => $this->asm->id,
            'status' => StockTransferStatus::Dispatched,
        ]);
        $item = $transfer->items()->create([
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $this->actingAs($this->asm);

        Livewire::test(CsrPendingDispatchesWidget::class)
            ->assertCanSeeTableRecords([$transfer]);

        StockTransferService::receive($transfer, [[
            'item_id' => $item->id,
            'accepted_quantity' => 4,
            'rejected_quantity' => 0,
        ]]);

        $this->assertDatabaseHas('agent_stocks', [
            'user_id' => $this->asm->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 4,
        ]);
    }
}
