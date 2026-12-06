<?php

namespace Tests\Feature\Services;

use App\Enums\AccountingPeriodStatus;
use App\Enums\DocumentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\AccountingPeriod;
use App\Models\AgentStock;
use App\Models\CreditCollection;
use App\Models\Customer;
use App\Models\DocumentFingerprint;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CreditNoteService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use App\Services\SalesRecordDeletionService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesRecordDeletionServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $agent;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        Storage::fake('s3');

        $this->admin = User::factory()->admin()->create();
        $this->agent = User::factory()->communitySalesRepresentative()->create([
            'stock_balance' => 0,
        ]);
        $this->customer = Customer::factory()->create();
    }

    private function makeSale(ProductType $productType, array $attributes = [], int $quantity = 3): SalesRecord
    {
        return SalesRecord::factory()->create(array_merge([
            'agent_id' => $this->agent->id,
            'agent_type' => 'community_sales_representative',
            'warehouse_id' => null,
            'customer_id' => $this->customer->id,
            'stock_source' => 'held',
            'status' => 'pending',
            'stock_deducted_at' => now(),
            'total_value' => 3000,
            'is_credit' => false,
            'credit_status' => null,
            'products' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 500,
                'quantity' => $quantity,
                'price' => 1000,
            ]],
        ], $attributes));
    }

    private function giveAgentStock(ProductType $productType, int $quantity): AgentStock
    {
        return AgentStock::factory()->create([
            'user_id' => $this->agent->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 500,
            'quantity' => $quantity,
        ]);
    }

    private function postedInvoice(SalesRecord $sale, float $amount): Invoice
    {
        return InvoiceService::post(InvoiceService::create([
            'type' => InvoiceType::Sales->value,
            'customer_id' => $sale->customer_id,
            'sales_record_id' => $sale->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Sale',
                'quantity' => 1,
                'unit_price' => $amount,
                'tax_rate' => 0,
            ]],
        ], $this->admin), $this->admin);
    }

    private function postedCollection(SalesRecord $sale, Invoice $invoice, float $amount): CreditCollection
    {
        Storage::disk('s3')->put('receipts/collections/proof.png', 'collection-proof');

        $collection = CreditCollection::create([
            'sales_record_id' => $sale->id,
            'collected_amount' => $amount,
            'collected_at' => now(),
            'collected_by' => $this->admin->id,
            'payment_proof_path' => 'receipts/collections/proof.png',
        ]);

        $voucher = PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $sale->customer_id,
            'party_name' => $this->customer->customer_name,
            'amount' => $amount,
            'credit_collection_id' => $collection->id,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => $amount,
            ]],
        ], $this->admin);

        PaymentVoucherService::post($voucher, $this->admin);

        return $collection;
    }

    public function test_pending_held_sale_deletion_restores_agent_stock_and_files(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);

        Storage::disk('s3')->put('receipts/sales-records/receipt.png', 'receipt-content');

        $sale = $this->makeSale($productType, [
            'receipt_path' => 'receipts/sales-records/receipt.png',
        ]);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Duplicate entry');

        $this->assertDatabaseMissing('sales_records', ['id' => $sale->id]);
        $this->assertSame(10, (int) AgentStock::query()->first()->fresh()->quantity);
        Storage::disk('s3')->assertMissing('receipts/sales-records/receipt.png');
        $this->assertSame(0, DocumentFingerprint::query()->count());
    }

    public function test_approved_cash_sale_deletion_restores_stock_balance_and_voids_invoice(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);
        $this->agent->update(['stock_balance' => 3000]);

        $sale = $this->makeSale($productType, ['status' => 'approved']);
        $invoice = $this->postedInvoice($sale, 3000);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Wrong customer');

        $this->assertDatabaseMissing('sales_records', ['id' => $sale->id]);
        $this->assertSame(10, (int) AgentStock::query()->first()->fresh()->quantity);
        $this->assertSame(0.0, (float) $this->agent->fresh()->stock_balance);

        $invoice->refresh();

        $this->assertSame(InvoiceStatus::Void, $invoice->status);
        $this->assertNull($invoice->sales_record_id);
        $this->assertSame('reversed', $invoice->journalEntry->fresh()->status->value);
    }

    public function test_partially_collected_credit_sale_reverses_voucher_and_keeps_balance_uncredited(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);

        $sale = $this->makeSale($productType, [
            'status' => 'approved',
            'is_credit' => true,
            'credit_status' => 'partially_collected',
        ]);
        $invoice = $this->postedInvoice($sale, 3000);
        $collection = $this->postedCollection($sale, $invoice, 1000);
        $voucher = PaymentVoucher::query()->firstOrFail();

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Customer cancelled');

        $this->assertDatabaseMissing('sales_records', ['id' => $sale->id]);
        $this->assertDatabaseMissing('credit_collections', ['id' => $collection->id]);
        $this->assertSame(10, (int) AgentStock::query()->first()->fresh()->quantity);
        $this->assertSame(0.0, (float) $this->agent->fresh()->stock_balance);
        $this->assertSame(VoucherStatus::Cancelled, $voucher->fresh()->status);
        $this->assertSame('reversed', $voucher->fresh()->journalEntry->fresh()->status->value);
        $this->assertSame(InvoiceStatus::Void, $invoice->fresh()->status);
        Storage::disk('s3')->assertMissing('receipts/collections/proof.png');
    }

    public function test_fully_collected_credit_sale_deletion_removes_credited_balance(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);
        $this->agent->update(['stock_balance' => 3000]);

        $sale = $this->makeSale($productType, [
            'status' => 'approved',
            'is_credit' => true,
            'credit_status' => 'collected',
        ]);
        $invoice = $this->postedInvoice($sale, 3000);
        $this->postedCollection($sale, $invoice, 3000);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Duplicate credit sale');

        $this->assertSame(0.0, (float) $this->agent->fresh()->stock_balance);
        $this->assertSame(InvoiceStatus::Void, $invoice->fresh()->status);
    }

    public function test_warehouse_fulfilled_sale_deletion_returns_stock_to_warehouse(): void
    {
        $productType = ProductType::factory()->create();
        $warehouse = Warehouse::factory()->create();

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 500,
            'quantity' => 7,
        ]);

        AgentStock::factory()->create([
            'user_id' => $this->agent->id,
            'product_type_id' => $productType->id,
            'product_name' => $productType->name,
            'grammage' => 500,
            'quantity' => 3,
        ]);

        $sale = $this->makeSale($productType, [
            'agent_type' => 'open_market',
            'warehouse_id' => $warehouse->id,
            'stock_source' => 'warehouse',
            'status' => 'approved',
        ]);

        $transfer = StockTransfer::factory()->create([
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $this->agent->id,
            'sales_record_id' => $sale->id,
            'source_type' => 'sales_record',
            'source_name' => "Sales #{$sale->id}",
            'status' => 'received',
            'received_at' => now(),
        ]);

        $transfer->items()->create([
            'product_type_id' => $productType->id,
            'grammage' => 500,
            'quantity' => 3,
            'rejected_quantity' => 0,
        ]);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Order not delivered');

        $this->assertDatabaseMissing('stock_transfers', ['id' => $transfer->id]);
        $this->assertSame(0, (int) AgentStock::query()->first()->fresh()->quantity);
        $this->assertSame(10, (int) Inventory::query()->first()->fresh()->quantity);
    }

    public function test_direct_warehouse_sale_deletion_restores_warehouse_inventory(): void
    {
        $productType = ProductType::factory()->create();
        $warehouse = Warehouse::factory()->create();

        $this->agent->update(['stock_balance' => 3000]);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 500,
            'quantity' => 7,
        ]);

        $sale = $this->makeSale($productType, [
            'agent_type' => 'warehouse_manager',
            'warehouse_id' => $warehouse->id,
            'stock_source' => 'warehouse',
            'status' => 'approved',
        ]);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Wrong stock source');

        $this->assertSame(10, (int) Inventory::query()->first()->fresh()->quantity);
        $this->assertSame(0.0, (float) $this->agent->fresh()->stock_balance);
    }

    public function test_rejected_sale_deletion_does_not_restore_stock_twice(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 10);

        $sale = $this->makeSale($productType, ['status' => 'rejected']);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Clean up rejected sale');

        $this->assertDatabaseMissing('sales_records', ['id' => $sale->id]);
        $this->assertSame(10, (int) AgentStock::query()->first()->fresh()->quantity);
    }

    public function test_deletion_is_blocked_when_the_accounting_period_is_closed(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);
        $this->agent->update(['stock_balance' => 3000]);

        $sale = $this->makeSale($productType, ['status' => 'approved']);
        $this->postedInvoice($sale, 3000);

        AccountingPeriod::query()
            ->forDate(now())
            ->update(['status' => AccountingPeriodStatus::Closed]);

        try {
            SalesRecordDeletionService::delete($sale, $this->admin->id, 'Should fail');
            $this->fail('Expected a closed-period validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('accounting_period', $exception->errors());
        }

        $this->assertDatabaseHas('sales_records', ['id' => $sale->id]);
        $this->assertSame(7, (int) AgentStock::query()->first()->fresh()->quantity);
    }

    public function test_non_admin_cannot_delete_a_sales_record(): void
    {
        $manager = User::factory()->manager()->create();
        $productType = ProductType::factory()->create();
        $sale = $this->makeSale($productType);

        $this->expectException(ValidationException::class);

        SalesRecordDeletionService::delete($sale, $manager->id, 'Not allowed');
    }

    public function test_posted_credit_note_is_reversed_when_the_sale_is_deleted(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);

        $sale = $this->makeSale($productType, ['status' => 'approved']);
        $invoice = $this->postedInvoice($sale, 3000);

        $creditNote = CreditNoteService::createForInvoice($invoice, $this->admin, [
            'credit_note_date' => now()->toDateString(),
            'reason' => 'Short delivery',
            'lines' => [[
                'description' => 'Short delivery',
                'quantity' => 1,
                'unit_price' => 500,
                'tax_rate' => 0,
            ]],
        ]);

        $creditNote = CreditNoteService::post($creditNote, $this->admin);

        $this->assertSame(DocumentStatus::Posted, $creditNote->status);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Credit note correction');

        $creditNote->refresh();
        $invoice->refresh();

        $this->assertSame(DocumentStatus::Void, $creditNote->status);
        $this->assertSame('reversed', $creditNote->journalEntry->fresh()->status->value);
        $this->assertSame(InvoiceStatus::Void, $invoice->status);
        $this->assertSame(0.0, (float) $invoice->amount_credited);
    }

    public function test_draft_invoice_is_removed_when_the_sale_is_deleted(): void
    {
        $productType = ProductType::factory()->create();
        $this->giveAgentStock($productType, 7);

        $sale = $this->makeSale($productType, ['status' => 'approved']);

        $invoice = InvoiceService::create([
            'type' => InvoiceType::Sales->value,
            'customer_id' => $sale->customer_id,
            'sales_record_id' => $sale->id,
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Sale',
                'quantity' => 1,
                'unit_price' => 3000,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        $this->assertSame(InvoiceStatus::Draft, $invoice->status);

        SalesRecordDeletionService::delete($sale, $this->admin->id, 'Draft cleanup');

        $this->assertDatabaseMissing('invoices', ['id' => $invoice->id]);
    }
}
