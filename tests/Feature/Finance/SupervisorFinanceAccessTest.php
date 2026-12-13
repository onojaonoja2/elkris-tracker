<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\DepreciationSchedule;
use App\Filament\Pages\FinanceSubledgers;
use App\Filament\Pages\FinancialReports;
use App\Filament\Pages\TaxStatutory;
use App\Filament\Resources\AccountingPeriods\AccountingPeriodResource;
use App\Filament\Resources\ChartOfAccounts\ChartOfAccountsResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\LandedCosts\LandedCostResource;
use App\Filament\Resources\PaymentVouchers\PaymentVoucherResource;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\AccountingPeriod;
use App\Models\ProductType;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingPeriodService;
use App\Services\AccountingService;
use App\Services\FinanceDocumentService;
use App\Services\PurchaseOrderService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SupervisorFinanceAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_supervisor_can_open_finance_and_procurement_screens(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([
            '/admin/chart-of-accounts',
            '/admin/journal-entries',
            '/admin/invoices',
            '/admin/credit-notes',
            '/admin/payment-vouchers',
            '/admin/accounting-periods',
            '/admin/bank-statement-lines',
            '/admin/financial-reports',
            '/admin/finance-subledgers',
            '/admin/tax-statutory',
            '/admin/fixed-assets',
            '/admin/depreciation-schedule',
            '/admin/debtor-ageing',
            '/admin/suppliers',
            '/admin/purchase-orders',
            '/admin/purchase-requisitions',
            '/admin/goods-receipt-notes',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_finance_navigation_stays_hidden_from_supervisors(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        foreach ([
            ChartOfAccountsResource::class,
            JournalEntryResource::class,
            InvoiceResource::class,
            PaymentVoucherResource::class,
            AccountingPeriodResource::class,
            FixedAssetResource::class,
        ] as $resource) {
            $this->assertFalse($resource::shouldRegisterNavigation());
        }

        $this->assertFalse(FinancialReports::shouldRegisterNavigation());
        $this->assertFalse(FinanceSubledgers::shouldRegisterNavigation());
        $this->assertFalse(TaxStatutory::shouldRegisterNavigation());
        $this->assertFalse(DepreciationSchedule::shouldRegisterNavigation());

        $this->assertTrue(PurchaseOrderResource::shouldRegisterNavigation());
    }

    public function test_supervisor_created_journal_entry_stays_draft_and_cannot_be_approved_by_supervisor(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);

        $receivable = AccountingService::accountFor('accounts_receivable');
        $revenue = AccountingService::accountFor('sales_revenue');

        Livewire::test(CreateJournalEntry::class)
            ->fillForm([
                'entry_date' => now()->toDateString(),
                'description' => 'Supervisor journal',
                'lines' => [
                    [
                        'account_id' => $receivable->id,
                        'debit' => 500,
                        'credit' => 0,
                    ],
                    [
                        'account_id' => $revenue->id,
                        'debit' => 0,
                        'credit' => 500,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $journal = JournalEntryResource::getModel()::query()
            ->where('description', 'Supervisor journal')
            ->firstOrFail();

        $this->assertSame('draft', $journal->status->value);

        $this->expectException(ValidationException::class);
        FinanceDocumentService::approve($journal, $supervisor);
    }

    public function test_supervisor_can_create_finance_master_data_but_not_close_periods(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);

        $this->assertTrue(ChartOfAccountsResource::canCreate());
        $this->assertTrue(AccountingPeriodResource::canCreate());

        $period = AccountingPeriod::create([
            'name' => 'Supervisor Period',
            'start_date' => now()->addMonths(2)->startOfMonth()->toDateString(),
            'end_date' => now()->addMonths(2)->endOfMonth()->toDateString(),
        ]);

        $this->expectException(ValidationException::class);
        AccountingPeriodService::close($period, $supervisor);
    }

    public function test_supervisor_can_create_procurement_records_but_cannot_approve_purchase_orders(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);

        $this->assertTrue(SupplierResource::canCreate());
        $this->assertTrue(PurchaseOrderResource::canCreate());
        $this->assertTrue(ShipmentResource::canCreate());
        $this->assertTrue(LandedCostResource::canCreate());

        $supplier = Supplier::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Supervisor Procurement Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);

        $order = PurchaseOrderService::create([
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'order_date' => now()->toDateString(),
            'items' => [[
                'product_type_id' => $productType->id,
                'description' => 'Supervisor order',
                'grammage' => 100,
                'quantity_ordered' => 5,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $supervisor);

        PurchaseOrderService::submit($order, $supervisor);

        $this->expectException(ValidationException::class);
        PurchaseOrderService::approve($order->fresh(), $supervisor);
    }

    public function test_supervisor_does_not_gain_payroll_or_approval_roles(): void
    {
        $supervisor = User::factory()->supervisor()->create();
        $this->actingAs($supervisor);

        $this->assertFalse($supervisor->isFinanceViewer());
        $this->assertTrue($supervisor->canAccessFinance());
        $this->assertFalse($supervisor->canApproveFinanceDocuments());
        $this->assertFalse($supervisor->isPayrollViewer());
        $this->assertFalse(PayrollRunResource::canViewAny());
    }
}
