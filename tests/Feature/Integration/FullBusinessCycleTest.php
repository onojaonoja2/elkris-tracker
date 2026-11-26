<?php

namespace Tests\Feature\Integration;

use App\Enums\InvoiceStatus;
use App\Enums\ReportFormat;
use App\Enums\ReportFrequency;
use App\Enums\ReportType;
use App\Enums\StatutoryRemittanceType;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\PayrollRun;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\ReportSubscription;
use App\Models\SalesRecord;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\DepreciationService;
use App\Services\FixedAssetService;
use App\Services\GoodsReceiptService;
use App\Services\InvoiceService;
use App\Services\PaymentVoucherService;
use App\Services\PayrollService;
use App\Services\PurchaseOrderService;
use App\Services\SalesRecordService;
use App\Services\ScheduledReportService;
use App\Services\TaxStatutoryService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FullBusinessCycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Customer $customer;

    private Supplier $supplier;

    private Warehouse $warehouse;

    private ProductType $productType;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $this->customer = Customer::factory()->create(['customer_name' => 'Cycle Customer']);
        $this->supplier = Supplier::factory()->create(['name' => 'Cycle Supplier']);
        $this->warehouse = Warehouse::factory()->create();
        $this->productType = ProductType::factory()->create([
            'name' => 'Cycle Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);
    }

    public function test_procurement_sales_payroll_assets_and_reporting_work_end_to_end(): void
    {
        Storage::fake('local');

        $order = $this->receiveProcuredStock();
        $invoice = $this->invoiceAndPaySupplier($order);

        $this->sellAndCollect();

        $payroll = $this->runPayroll();
        $asset = $this->runDepreciation();
        $report = $this->generateScheduledReport();

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $this->warehouse->id,
            'product_type_id' => $this->productType->id,
            'quantity' => 10,
        ]);
        $this->assertSame(10, (int) Inventory::query()->sum('quantity'));

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame('paid', $payroll->status->value);
        $this->assertSame(10_000.0, (float) $asset->fresh()->accumulated_depreciation);
        Storage::disk('local')->assertExists($report);

        $trial = AccountingService::trialBalance(now()->startOfYear(), now());
        $this->assertSame(
            round((float) $trial->sum('debit'), 2),
            round((float) $trial->sum('credit'), 2),
        );

        $profit = AccountingService::profitAndLoss(now()->startOfYear(), now());
        $this->assertSame(
            round((float) $profit['total_income'] - (float) $profit['total_expenses'], 2),
            round((float) $profit['net_profit'], 2),
        );

        $balanceSheet = AccountingService::balanceSheet(now());
        $this->assertSame(
            round((float) $balanceSheet['total_assets'], 2),
            round((float) $balanceSheet['total_liabilities_and_equity'], 2),
        );
    }

    private function receiveProcuredStock(): PurchaseOrder
    {
        $order = PurchaseOrderService::create([
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $this->productType->id,
                'description' => 'Cycle Product 100g',
                'grammage' => 100,
                'quantity_ordered' => 10,
                'unit_price' => 100,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        PurchaseOrderService::submit($order, $this->admin);
        PurchaseOrderService::approve($order->fresh(), $this->admin);
        PurchaseOrderService::send($order->fresh(), $this->admin);

        $order = $order->fresh(['items']);

        $receipt = GoodsReceiptService::create([
            'purchase_order_id' => $order->id,
            'warehouse_id' => $this->warehouse->id,
            'received_date' => now()->toDateString(),
            'items' => [[
                'purchase_order_item_id' => $order->items->first()->id,
                'quantity_received' => 10,
                'quantity_rejected' => 0,
                'unit_cost' => 100,
                'batch_number' => 'CYCLE-BATCH-001',
                'expiry_date' => now()->addYear()->toDateString(),
            ]],
        ], $this->admin);

        GoodsReceiptService::post($receipt, $this->admin);

        return $order->fresh();
    }

    private function invoiceAndPaySupplier(PurchaseOrder $order): Invoice
    {
        $receipt = $order->goodsReceiptNotes()->firstOrFail();

        $invoice = InvoiceService::create([
            'type' => 'purchase',
            'supplier_id' => $this->supplier->id,
            'vendor_name' => $this->supplier->name,
            'purchase_order_id' => $order->id,
            'goods_receipt_note_id' => $receipt->id,
            'invoice_date' => now()->toDateString(),
            'wht_rate' => 5,
            'lines' => [[
                'description' => 'Cycle Product 100g',
                'quantity' => 10,
                'unit_price' => 100,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        InvoiceService::post($invoice, $this->admin);

        $voucher = PaymentVoucherService::create([
            'type' => 'payment',
            'voucher_date' => now()->toDateString(),
            'party_type' => Supplier::class,
            'party_id' => $this->supplier->id,
            'party_name' => $this->supplier->name,
            'amount' => 1000,
            'wht_base' => 1000,
            'wht_rate' => 5,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 1000,
            ]],
        ], $this->admin);

        PaymentVoucherService::post($voucher, $this->admin);

        TaxStatutoryService::remit(
            StatutoryRemittanceType::Wht,
            50,
            now(),
            AccountingService::accountFor('bank'),
            $this->admin,
            now()->startOfMonth(),
            now()->endOfMonth(),
            'CYCLE-WHT-001',
        );

        return $invoice->fresh();
    }

    private function sellAndCollect(): void
    {
        $sale = SalesRecord::factory()->create([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->customer_name,
            'agent_id' => $this->admin->id,
            'is_credit' => true,
            'status' => 'pending',
            'stock_source' => 'held',
            'total_value' => 1000,
            'payment_proof_path' => 'receipts/cycle-proof.jpg',
            'products' => [[
                'product_name' => 'Cycle Product',
                'grammage' => 100,
                'quantity' => 10,
                'price' => 100,
            ]],
        ]);

        SalesRecordService::approve($sale, [], $this->admin->id);

        $invoice = Invoice::query()->where('sales_record_id', $sale->id)->firstOrFail();

        $this->assertSame(InvoiceStatus::Posted, $invoice->status);

        SalesRecordService::recordCollection($sale->fresh(), [
            'collected_amount' => 1000,
        ], $this->admin->id);

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
    }

    private function runPayroll(): PayrollRun
    {
        Employee::factory()->create([
            'basic_salary' => 300_000,
            'housing_allowance' => 100_000,
            'transport_allowance' => 50_000,
            'other_allowances' => 20_000,
        ]);

        $run = PayrollService::create([], $this->admin);
        $run = PayrollService::approve($run, $this->admin);
        $run = PayrollService::pay($run, $this->admin, AccountingService::accountFor('bank')->id);

        TaxStatutoryService::remit(
            StatutoryRemittanceType::Paye,
            (float) $run->paye_total,
            now(),
            AccountingService::accountFor('bank'),
            $this->admin,
            $run->period_start,
            $run->period_end,
            'CYCLE-PAYE-001',
        );

        return $run;
    }

    private function runDepreciation(): FixedAsset
    {
        $asset = FixedAsset::factory()->create([
            'acquisition_date' => now()->subMonth()->toDateString(),
            'cost' => 120_000,
            'residual_value' => 0,
            'useful_life_months' => 12,
            'accumulated_depreciation' => 0,
            'created_by' => $this->admin->id,
        ]);

        FixedAssetService::capitalize(
            $asset,
            AccountingService::accountFor('bank'),
            $this->admin,
            now(),
        );

        DepreciationService::run(now()->startOfMonth(), now()->endOfMonth(), $this->admin);

        return $asset;
    }

    private function generateScheduledReport(): string
    {
        $subscription = ReportSubscription::create([
            'user_id' => $this->admin->id,
            'name' => 'Cycle sales report',
            'report_type' => ReportType::SalesSummary,
            'format' => ReportFormat::Csv,
            'frequency' => ReportFrequency::Monthly,
            'is_active' => true,
        ]);

        return ScheduledReportService::run($subscription, true);
    }
}
