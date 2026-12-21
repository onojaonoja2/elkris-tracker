<?php

namespace Tests\Feature\Finance;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\AccountingPeriod;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentVoucher;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CustomerAccountService;
use App\Services\InvoicePaymentService;
use App\Services\InvoiceService;
use App\Services\StaffOrderService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class InvoicePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_full_redemption_posts_receipt_journal_and_settles_invoice(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->createInvoice($customer, 500);
        $accountant = User::factory()->accountant()->create();

        $voucher = InvoicePaymentService::redeem($invoice, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'reference' => 'REDEEM-FULL-1',
        ]);

        $invoice->refresh();

        $this->assertSame(VoucherType::Receipt, $voucher->type);
        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame(500.0, (float) $voucher->amount);
        $this->assertSame('REDEEM-FULL-1', $voucher->reference);
        $this->assertNotNull($voucher->journal_entry_id);
        $this->assertSame($accountant->id, $voucher->posted_by);

        $this->assertDatabaseHas('voucher_allocations', [
            'payment_voucher_id' => $voucher->id,
            'invoice_id' => $invoice->id,
            'amount' => 500,
        ]);

        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(500.0, (float) $invoice->amount_paid);
        $this->assertSame(0.0, (float) $invoice->balance);

        $entry = $voucher->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(500.0, (float) $lines['1010']->debit);
        $this->assertSame(500.0, (float) $lines['1100']->credit);

        $summary = CustomerAccountService::summary($customer->fresh());
        $this->assertSame(500.0, $summary['total_invoiced']);
        $this->assertSame(500.0, $summary['total_paid']);
        $this->assertSame(0.0, $summary['total_pending']);
        $this->assertSame(1, $summary['payments']->count());
    }

    public function test_partial_redemption_updates_balance_and_can_be_settled_later(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->createInvoice($customer, 500);
        $accountant = User::factory()->accountant()->create();

        $firstVoucher = InvoicePaymentService::redeem($invoice, $accountant, [
            'payment_status' => 'partial',
            'amount_paid' => 200,
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
            'reference' => 'REDEEM-PART-1',
        ]);

        $invoice->refresh();

        $this->assertSame(VoucherStatus::Posted, $firstVoucher->status);
        $this->assertSame(200.0, (float) $firstVoucher->amount);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame(200.0, (float) $invoice->amount_paid);
        $this->assertSame(300.0, (float) $invoice->balance);

        $summary = CustomerAccountService::summary($customer->fresh());
        $this->assertSame(200.0, $summary['total_paid']);
        $this->assertSame(300.0, $summary['total_pending']);

        $secondVoucher = InvoicePaymentService::redeem($invoice, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'reference' => 'REDEEM-FULL-2',
        ]);

        $invoice->refresh();

        $this->assertSame(300.0, (float) $secondVoucher->amount);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(500.0, (float) $invoice->amount_paid);
        $this->assertSame(0.0, (float) $invoice->balance);
        $this->assertSame(2, PaymentVoucher::query()->where('party_id', $customer->id)->count());
    }

    public function test_invalid_redemption_inputs_and_ineligible_invoices_are_rejected(): void
    {
        $customer = Customer::factory()->create();
        $accountant = User::factory()->accountant()->create();
        $invoice = $this->createInvoice($customer, 500);

        foreach ([0, 500, 600] as $invalidAmount) {
            $this->assertRedeemFails($invoice, $accountant, [
                'payment_status' => 'partial',
                'amount_paid' => $invalidAmount,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ], 'amount_paid');
        }

        $draft = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'lines' => [[
                'description' => 'Draft item',
                'quantity' => 1,
                'unit_price' => 100,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        $this->assertRedeemFails($draft, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $void = $this->createInvoice($customer, 150);
        InvoiceService::void($void, $this->admin, 'Void test');

        $this->assertRedeemFails($void, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $purchase = InvoiceService::post(InvoiceService::create([
            'type' => 'purchase',
            'vendor_name' => 'Supplier Ltd',
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Purchase item',
                'quantity' => 1,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $this->admin), $this->admin);

        $this->assertRedeemFails($purchase, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $this->assertRedeemFails($invoice, User::factory()->rep()->create(), [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $this->assertRedeemFails($invoice, User::factory()->auditor()->create(), [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Posted, $invoice->status);
        $this->assertSame(0.0, (float) $invoice->amount_paid);
        $this->assertSame(500.0, (float) $invoice->balance);
        $this->assertSame(0, PaymentVoucher::query()->where('party_id', $customer->id)->count());

        InvoicePaymentService::redeem($invoice, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $this->assertRedeemFails($invoice->fresh(), $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);
    }

    public function test_closed_period_blocks_redemption_without_partial_writes(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->createInvoice($customer, 500);
        $accountant = User::factory()->accountant()->create();

        AccountingPeriod::query()->forDate(now())->update(['status' => 'closed']);

        $this->assertRedeemFails($invoice, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ], 'entry_date');

        $invoice->refresh();

        $this->assertSame(InvoiceStatus::Posted, $invoice->status);
        $this->assertSame(0.0, (float) $invoice->amount_paid);
        $this->assertSame(500.0, (float) $invoice->balance);
        $this->assertSame(0, PaymentVoucher::query()->where('party_id', $customer->id)->count());
    }

    public function test_redemption_does_not_change_linked_order_or_delivery_status(): void
    {
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create([
            'name' => 'Redeem Order Product '.Str::uuid(),
            'available_grammages' => [100],
        ]);
        $accountant = User::factory()->accountant()->create();

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 2,
                'price' => 100,
            ]],
        ], $accountant);

        InvoicePaymentService::redeem($order->invoice, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $order->refresh();

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNull($order->delivered_at);
        $this->assertSame('issued', $order->deliveryNote->status);
        $this->assertSame(InvoiceStatus::Paid, $order->invoice->fresh()->status);
    }

    public function test_fulfil_redeem_action_works_on_invoices_list_and_view_page(): void
    {
        $customer = Customer::factory()->create();
        $accountant = User::factory()->accountant()->create();
        $listInvoice = $this->createInvoice($customer, 400);
        $viewInvoice = $this->createInvoice($customer, 300);

        $this->actingAs($accountant);

        Livewire::test(ListInvoices::class)
            ->assertSuccessful()
            ->assertTableActionVisible('redeemInvoicePayment', $listInvoice)
            ->callTableAction('redeemInvoicePayment', $listInvoice->id, [
                'payment_status' => 'full',
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'reference' => 'UI-LIST-FULL',
            ])
            ->assertHasNoTableActionErrors()
            ->assertNotified('Invoice payment recorded');

        $this->assertSame(InvoiceStatus::Paid, $listInvoice->fresh()->status);

        Livewire::test(ViewInvoice::class, ['record' => $viewInvoice->id])
            ->assertSuccessful()
            ->assertActionVisible('redeemInvoicePayment')
            ->callAction('redeemInvoicePayment', [
                'payment_status' => 'partial',
                'amount_paid' => 100,
                'payment_method' => 'bank_transfer',
                'payment_date' => now()->toDateString(),
                'reference' => 'UI-VIEW-PART',
            ])
            ->assertHasNoActionErrors();

        $viewInvoice->refresh();
        $this->assertSame(InvoiceStatus::PartiallyPaid, $viewInvoice->status);
        $this->assertSame(100.0, (float) $viewInvoice->amount_paid);
        $this->assertSame(200.0, (float) $viewInvoice->balance);
    }

    public function test_fulfil_redeem_action_is_hidden_for_ineligible_invoices_and_roles(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->createInvoice($customer, 400);
        $paid = $this->createInvoice($customer, 100);
        $purchase = InvoiceService::post(InvoiceService::create([
            'type' => 'purchase',
            'vendor_name' => 'Supplier Ltd',
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Purchase item',
                'quantity' => 1,
                'unit_price' => 200,
                'tax_rate' => 0,
            ]],
        ], $this->admin), $this->admin);

        InvoicePaymentService::redeem($paid, User::factory()->accountant()->create(), [
            'payment_status' => 'full',
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
        ]);

        $this->actingAs($this->admin);

        Livewire::test(ListInvoices::class)
            ->assertTableActionHidden('redeemInvoicePayment', $paid)
            ->assertTableActionHidden('redeemInvoicePayment', $purchase);

        $this->actingAs(User::factory()->auditor()->create());

        Livewire::test(ListInvoices::class)
            ->assertTableActionHidden('redeemInvoicePayment', $invoice);
    }

    public function test_warehouse_manager_can_redeem_invoice_for_order_they_raised(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create([
            'name' => 'WM Redeem Product '.Str::uuid(),
            'available_grammages' => [100],
        ]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 1,
                'price' => 100,
            ]],
        ], $manager);

        $this->actingAs($manager);

        Livewire::test(ListInvoices::class)
            ->assertSuccessful()
            ->assertTableActionVisible('redeemInvoicePayment', $order->invoice)
            ->callTableAction('redeemInvoicePayment', $order->invoice->id, [
                'payment_status' => 'full',
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
            ])
            ->assertHasNoTableActionErrors();

        $this->assertSame(InvoiceStatus::Paid, $order->invoice->fresh()->status);
    }

    public function test_customer_account_modal_and_customer_edit_page_expose_redeem_action(): void
    {
        $customer = Customer::factory()->create(['customer_name' => 'Redeem Customer']);
        $order = Order::factory()->create(['customer_id' => $customer->id]);
        $modalInvoice = $this->createInvoice($customer, 450);
        $invoice = $this->createInvoice($customer, 500);

        $this->actingAs($this->admin);

        Livewire::test(ManageOrders::class)
            ->mountTableAction('customerAccount', $order->id)
            ->assertMountedActionModalSee('Fulfil / Redeem');

        Livewire::test(ListCustomers::class)
            ->mountTableAction('accountSummary', $customer->id)
            ->assertMountedActionModalSee('Fulfil / Redeem')
            ->callAction('redeemCustomerAccountPayment', [
                'invoice_id' => $modalInvoice->id,
                'payment_status' => 'partial',
                'amount_paid' => 150,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'reference' => 'CUSTOMER-MODAL-PART',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(InvoiceStatus::PartiallyPaid, $modalInvoice->fresh()->status);
        $this->assertSame(150.0, (float) $modalInvoice->fresh()->amount_paid);
        $this->assertSame(300.0, (float) $modalInvoice->fresh()->balance);

        Livewire::test(EditCustomer::class, ['record' => $customer->getKey()])
            ->assertSuccessful()
            ->assertActionVisible('redeemCustomerPayment')
            ->callAction('redeemCustomerPayment', [
                'invoice_id' => $invoice->id,
                'payment_status' => 'full',
                'payment_method' => 'bank_transfer',
                'payment_date' => now()->toDateString(),
                'reference' => 'CUSTOMER-PAGE-FULL',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertSame(2, PaymentVoucher::query()->where('party_id', $customer->id)->count());
    }

    private function createInvoice(Customer $customer, float $amount): Invoice
    {
        $invoice = InvoiceService::create([
            'type' => 'sales',
            'customer_id' => $customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'lines' => [[
                'description' => 'Invoice payment test item',
                'quantity' => 1,
                'unit_price' => $amount,
                'tax_rate' => 0,
            ]],
        ], $this->admin);

        return InvoiceService::post($invoice, $this->admin);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function assertRedeemFails(
        Invoice $invoice,
        User $actor,
        array $data,
        string $field = 'payment_status',
    ): void {
        try {
            InvoicePaymentService::redeem($invoice, $actor, $data);
            $this->fail('Expected invoice redemption to fail validation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }
}
