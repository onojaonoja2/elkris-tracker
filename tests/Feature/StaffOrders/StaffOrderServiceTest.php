<?php

namespace Tests\Feature\StaffOrders;

use App\Enums\InvoiceStatus;
use App\Enums\OrderStatus;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\AccountingPeriod;
use App\Models\Customer;
use App\Models\DeliveryNote;
use App\Models\Inventory;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PaymentVoucher;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\SalesRecord;
use App\Models\SalesRegion;
use App\Models\State;
use App\Models\StockTransaction;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AccountingService;
use App\Services\CustomerAccountService;
use App\Services\InvoiceService;
use App\Services\OrderDeletionService;
use App\Services\PaymentVoucherService;
use App\Services\StaffOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StaffOrderServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_creates_order_with_immediate_stock_invoice_and_delivery_note(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['type' => 'central']);
        $productType = ProductType::factory()->create(['name' => 'Ora Herbal Mix', 'available_grammages' => [100, 200]]);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 20,
        ]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'price_tier' => 'retail',
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 5,
                'price' => 100,
            ]],
        ], $accountant);

        $this->assertTrue($order->isStaffRaised());
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame('warehouse', $order->stock_source);
        $this->assertSame($warehouse->id, $order->warehouse_id);
        $this->assertSame(500.0, (float) $order->total_price);
        $this->assertSame($accountant->id, $order->user_id);

        $invoice = $order->invoice;
        $this->assertNotNull($invoice);
        $this->assertSame($order->id, $invoice->order_id);
        $this->assertSame(InvoiceStatus::Posted, $invoice->status);
        $this->assertNotNull($invoice->journal_entry_id);
        $this->assertSame(500.0, (float) $invoice->total);
        $this->assertStringStartsWith('INV-', $invoice->number);
        $this->assertDatabaseHas('accounts', ['code' => '1100']);
        $this->assertDatabaseHas('accounts', ['code' => '4000']);
        $this->assertSame(1, AccountingPeriod::query()->forDate(now())->count());

        $deliveryNote = $order->deliveryNote;
        $this->assertNotNull($deliveryNote);
        $this->assertStringStartsWith('DN-', $deliveryNote->number);
        $this->assertSame($warehouse->id, $deliveryNote->warehouse_id);
        $this->assertSame('issued', $deliveryNote->status);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 15,
        ]);

        $this->assertDatabaseHas('stock_transactions', [
            'type' => 'disbursed',
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 5,
            'warehouse_id' => $warehouse->id,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
        ]);
    }

    public function test_accountant_creates_new_customer_and_stock_goes_negative_when_warehouse_has_not_uploaded_stock(): void
    {
        $accountant = User::factory()->accountant()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Bitters', 'available_grammages' => [100, 200]]);

        $order = StaffOrderService::create([
            'customer_id' => null,
            'new_customer_name' => 'New Buyer',
            'new_customer_phone' => '08012345678',
            'warehouse_id' => $warehouse->id,
            'price_tier' => 'retail',
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 7,
                'price' => 50,
            ]],
        ], $accountant);

        $customer = Customer::query()->find($order->customer_id);
        $this->assertNotNull($customer);
        $this->assertSame('New Buyer', $customer->customer_name);
        $this->assertSame('08012345678', $customer->phone_number);
        $this->assertSame($accountant->id, $customer->agent_id);

        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => -7,
        ]);

        $this->assertSame(InvoiceStatus::Posted, $order->invoice->status);
        $this->assertSame(350.0, (float) $order->invoice->total);
    }

    public function test_missing_unit_price_is_derived_from_carton_price_and_carton_units(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Carton Derived Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10],
            ],
        ]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 2,
                'pieces' => 0,
                'price' => null,
                'carton_price' => 1000,
            ]],
        ], $accountant);

        $product = $order->products()->firstOrFail();

        $this->assertSame(10, $product->carton_quantity);
        $this->assertSame(20, $product->quantity);
        $this->assertSame(100.0, (float) $product->price);
        $this->assertSame(1000.0, (float) $product->carton_price);
        $this->assertSame(2000.0, (float) $order->total_price);
        $this->assertSame(2000.0, (float) $order->invoice->total);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => -20,
        ]);
    }

    public function test_derived_unit_price_is_rounded_when_carton_price_does_not_divide_evenly(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Uneven Carton Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 12],
            ],
        ]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 1,
                'pieces' => 1,
                'price' => null,
                'carton_price' => 1000,
            ]],
        ], $accountant);

        $product = $order->products()->firstOrFail();

        $this->assertSame(83.33, (float) $product->price);
        $this->assertSame(1083.33, (float) $order->total_price);
    }

    public function test_entered_unit_price_is_not_overwritten_by_carton_price(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Manual Price Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10],
            ],
        ]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 1,
                'pieces' => 0,
                'price' => 90,
                'carton_price' => 1000,
            ]],
        ], $accountant);

        $product = $order->products()->firstOrFail();

        $this->assertSame(90.0, (float) $product->price);
        $this->assertSame(1000.0, (float) $order->total_price);
    }

    public function test_general_accountant_and_warehouse_manager_can_raise_orders_from_any_active_warehouse(): void
    {
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Capsules', 'available_grammages' => [100]]);
        $customer = Customer::factory()->create();

        $generalAccountant = User::factory()->generalAccountant()->create();
        $this->actingAs($generalAccountant);
        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 2,
                'price' => 75,
            ]],
        ], $generalAccountant);

        $this->assertTrue($order->isStaffRaised());
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => -2,
        ]);

        $warehouseManager = User::factory()->warehouseManager()->create();
        $this->actingAs($warehouseManager);
        $managerOrder = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 3,
                'price' => 75,
            ]],
        ], $warehouseManager);

        $this->assertTrue($managerOrder->isStaffRaised());
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => -5,
        ]);
    }

    public function test_region_scoped_accountant_can_raise_order_for_any_customer_and_still_see_it(): void
    {
        $geoRegion = Region::create(['name' => 'Test Geo Region', 'code' => 'TGR']);
        $region = SalesRegion::create(['name' => 'Test Sales Region', 'code' => 'TSR']);
        $state = State::create([
            'name' => 'Test State',
            'code' => 'TS1',
            'region_id' => $geoRegion->id,
            'sales_region_id' => $region->id,
        ]);
        $otherState = State::create([
            'name' => 'Other State',
            'code' => 'TS2',
            'region_id' => $geoRegion->id,
            'sales_region_id' => null,
        ]);
        $accountant = User::factory()->accountant()->create(['sales_region_id' => $region->id]);
        $customer = Customer::factory()->create(['state_id' => $otherState->id]);
        $warehouse = Warehouse::factory()->create(['is_active' => true, 'state_id' => $state->id]);
        $productType = ProductType::factory()->create(['name' => 'Regional Product', 'available_grammages' => [100]]);

        $this->actingAs($accountant);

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
        ], $accountant);

        $this->assertSame($customer->id, $order->customer_id);
        $this->assertTrue(OrderResource::getEloquentQuery()->whereKey($order->id)->exists());
    }

    public function test_unauthorised_roles_cannot_raise_staff_orders(): void
    {
        $auditor = User::factory()->auditor()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Tea', 'available_grammages' => [100]]);

        $this->expectException(ValidationException::class);

        StaffOrderService::create([
            'customer_id' => Customer::factory()->create()->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 1,
                'price' => 10,
            ]],
        ], $auditor);
    }

    public function test_closed_accounting_period_blocks_staff_order_creation_atomically(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Closed Period Product', 'available_grammages' => [100]]);

        AccountingPeriod::create([
            'name' => now()->format('F Y'),
            'start_date' => now()->startOfMonth()->toDateString(),
            'end_date' => now()->endOfMonth()->toDateString(),
            'status' => 'closed',
        ]);

        try {
            StaffOrderService::create([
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
            ], $accountant);

            $this->fail('Closed accounting period should block staff order creation.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString(
                'closed',
                strtolower(collect($exception->errors())->flatten()->implode(' ')),
            );
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(0, DeliveryNote::query()->count());
        $this->assertDatabaseMissing('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
        ]);
    }

    public function test_staff_order_delivery_confirmation_updates_customer_lifetime_purchases(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Delivery Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 4,
                'price' => 25,
            ]],
        ], $accountant);

        $delivered = StaffOrderService::confirmDelivery($order, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
            'reference' => 'FULL-PAYMENT-1',
        ]);

        $invoice = $delivered->invoice->fresh();

        $this->assertSame(OrderStatus::Delivered, $delivered->status);
        $this->assertNotNull($delivered->delivered_at);
        $this->assertSame($accountant->id, $delivered->delivered_by);
        $this->assertSame('delivered', $delivered->deliveryNote->status);
        $this->assertNotNull($delivered->deliveryNote->delivered_at);
        $this->assertSame(4, $customer->fresh()->lifetime_purchases['Delivery Product - 100g'] ?? null);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(100.0, (float) $invoice->amount_paid);
        $this->assertSame(0.0, (float) $invoice->balance);

        $voucher = PaymentVoucher::query()
            ->where('party_type', Customer::class)
            ->where('party_id', $customer->id)
            ->where('type', VoucherType::Receipt->value)
            ->firstOrFail();

        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame(100.0, (float) $voucher->amount);
        $this->assertSame('FULL-PAYMENT-1', $voucher->reference);
        $this->assertNotNull($voucher->journal_entry_id);
        $this->assertDatabaseHas('voucher_allocations', [
            'payment_voucher_id' => $voucher->id,
            'invoice_id' => $invoice->id,
            'amount' => 100,
        ]);

        $summary = CustomerAccountService::summary($customer->fresh());
        $this->assertSame(100.0, $summary['total_invoiced']);
        $this->assertSame(100.0, $summary['total_paid']);
        $this->assertSame(0.0, $summary['total_pending']);
        $this->assertSame(0.0, $summary['overdue_amount']);
        $this->assertSame(1, $summary['payments']->count());
        $this->assertSame(0, SalesRecord::query()->where('customer_id', $customer->id)->count());
    }

    public function test_warehouse_manager_can_confirm_fulfilment_with_partial_payment_updates_invoice_and_customer(): void
    {
        $accountant = User::factory()->accountant()->create();
        $warehouseManager = User::factory()->warehouseManager()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Partial Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 5,
                'price' => 100,
            ]],
        ], $accountant);

        $delivered = StaffOrderService::confirmDelivery($order, $warehouseManager, [
            'payment_status' => 'partial',
            'amount_paid' => 200,
            'payment_method' => 'cash',
            'payment_date' => now()->toDateString(),
            'reference' => 'PART-PAYMENT-1',
        ]);

        $invoice = $delivered->invoice->fresh();

        $this->assertSame(OrderStatus::Delivered, $delivered->status);
        $this->assertSame($warehouseManager->id, $delivered->delivered_by);
        $this->assertSame(InvoiceStatus::PartiallyPaid, $invoice->status);
        $this->assertSame(200.0, (float) $invoice->amount_paid);
        $this->assertSame(300.0, (float) $invoice->balance);

        $voucher = PaymentVoucher::query()
            ->where('party_id', $customer->id)
            ->where('type', VoucherType::Receipt->value)
            ->firstOrFail();

        $this->assertSame(VoucherStatus::Posted, $voucher->status);
        $this->assertSame(200.0, (float) $voucher->amount);
        $this->assertSame('cash', $voucher->payment_method);
        $this->assertNotNull($voucher->journal_entry_id);

        $summary = CustomerAccountService::summary($customer->fresh());
        $this->assertSame(500.0, $summary['total_invoiced']);
        $this->assertSame(200.0, $summary['total_paid']);
        $this->assertSame(300.0, $summary['total_pending']);
        $this->assertSame(1, $summary['payments']->count());
    }

    public function test_staff_order_can_be_confirmed_without_payment_and_keeps_invoice_outstanding(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'No Payment Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 5,
                'price' => 100,
            ]],
        ], $accountant);

        $delivered = StaffOrderService::confirmDelivery($order, $accountant, [
            'payment_status' => 'no_payment',
        ]);

        $invoice = $delivered->invoice->fresh();

        $this->assertSame(OrderStatus::Delivered, $delivered->status);
        $this->assertNotNull($delivered->delivered_at);
        $this->assertSame($accountant->id, $delivered->delivered_by);
        $this->assertSame('delivered', $delivered->deliveryNote->status);
        $this->assertNotNull($delivered->deliveryNote->delivered_at);
        $this->assertSame(5, $customer->fresh()->lifetime_purchases['No Payment Product - 100g'] ?? null);
        $this->assertSame(InvoiceStatus::Posted, $invoice->status);
        $this->assertSame(0.0, (float) $invoice->amount_paid);
        $this->assertSame(500.0, (float) $invoice->balance);
        $this->assertSame(0, PaymentVoucher::query()->where('party_id', $customer->id)->count());

        $summary = CustomerAccountService::summary($customer->fresh());
        $this->assertSame(500.0, $summary['total_invoiced']);
        $this->assertSame(0.0, $summary['total_paid']);
        $this->assertSame(500.0, $summary['total_pending']);
        $this->assertSame(0, $summary['payments']->count());
    }

    public function test_invalid_partial_payment_amounts_fail_and_leave_order_unchanged(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Invalid Partial Product', 'available_grammages' => [100]]);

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
        ], $accountant);

        foreach ([0, 100, 150] as $invalidAmount) {
            try {
                StaffOrderService::confirmDelivery($order, $accountant, [
                    'payment_status' => 'partial',
                    'amount_paid' => $invalidAmount,
                    'payment_method' => 'bank_transfer',
                    'payment_date' => now()->toDateString(),
                ]);

                $this->fail('Invalid partial payment amount should fail: '.$invalidAmount);
            } catch (ValidationException) {
                // expected
            }
        }

        $order->refresh();

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNull($order->delivered_at);
        $this->assertSame(InvoiceStatus::Posted, $order->invoice->fresh()->status);
        $this->assertSame(0.0, (float) $order->invoice->fresh()->amount_paid);
        $this->assertSame(0, PaymentVoucher::query()->where('party_id', $customer->id)->count());
        $this->assertSame('issued', $order->deliveryNote->status);
    }

    public function test_closed_accounting_period_blocks_fulfilment_and_payment_posting(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Closed Fulfilment Product', 'available_grammages' => [100]]);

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
        ], $accountant);

        AccountingPeriod::query()->forDate(now())->update(['status' => 'closed']);

        try {
            StaffOrderService::confirmDelivery($order, $accountant, [
                'payment_status' => 'full',
                'payment_method' => 'bank_transfer',
                'payment_date' => now()->toDateString(),
            ]);

            $this->fail('Closed accounting period should block fulfilment payment posting.');
        } catch (ValidationException) {
            // expected
        }

        $order->refresh();

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertNull($order->delivered_at);
        $this->assertSame(0, PaymentVoucher::query()->where('party_id', $customer->id)->count());
        $this->assertSame('issued', $order->deliveryNote->status);
    }

    public function test_confirming_an_already_paid_invoice_does_not_create_a_duplicate_voucher(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Prepaid Product', 'available_grammages' => [100]]);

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
        ], $accountant);

        $invoice = $order->invoice;
        $voucher = PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $customer->id,
            'party_name' => $customer->customer_name,
            'amount' => 100,
            'bank_account_id' => AccountingService::accountFor('bank')?->id,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 100,
            ]],
        ], $accountant);
        PaymentVoucherService::post($voucher, $accountant);

        $delivered = StaffOrderService::confirmDelivery($order, $accountant, [
            'payment_status' => 'full',
            'payment_method' => 'bank_transfer',
            'payment_date' => now()->toDateString(),
        ]);

        $this->assertSame(OrderStatus::Delivered, $delivered->status);
        $this->assertSame(InvoiceStatus::Paid, $delivered->invoice->fresh()->status);
        $this->assertSame(1, PaymentVoucher::query()->where('party_id', $customer->id)->count());
    }

    public function test_invoice_flag_workflow_is_non_blocking_and_requires_appropriate_roles(): void
    {
        $accountant = User::factory()->accountant()->create();
        $generalAccountant = User::factory()->generalAccountant()->create();
        $warehouseManager = User::factory()->warehouseManager()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Flag Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 1,
                'price' => 200,
            ]],
        ], $accountant);

        $invoice = $order->invoice;

        try {
            InvoiceService::flag($invoice, $warehouseManager, 'Not allowed');
            $this->fail('Warehouse manager should not be able to flag invoices.');
        } catch (ValidationException) {
            // expected
        }

        $flagged = InvoiceService::flag($invoice, $accountant, 'Confirm delivery address');

        $this->assertTrue($flagged->isFlagged());
        $this->assertSame(InvoiceStatus::Posted, $flagged->status);
        $this->assertSame('Confirm delivery address', $flagged->flag_reason);

        $resolved = InvoiceService::resolveFlag($flagged, $accountant, 'Checked and cleared');

        $this->assertFalse($resolved->isFlagged());
        $this->assertNotNull($resolved->flag_resolved_at);
        $this->assertSame($accountant->id, $resolved->flag_resolved_by);
        $this->assertSame('Checked and cleared', $resolved->flag_resolution_notes);
        $this->assertSame(InvoiceStatus::Posted, $resolved->status);

        $flaggedAgain = InvoiceService::flag($resolved, $generalAccountant, 'Second check');
        $resolvedByGeneralAccountant = InvoiceService::resolveFlag($flaggedAgain, $generalAccountant, 'Cleared');

        $this->assertFalse($resolvedByGeneralAccountant->isFlagged());
        $this->assertSame($generalAccountant->id, $resolvedByGeneralAccountant->flag_resolved_by);
    }

    public function test_customer_account_summary_aggregates_invoices_payments_and_pending_balance(): void
    {
        $accountant = User::factory()->accountant()->create();
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Account Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 5,
                'price' => 100,
            ]],
        ], $accountant);

        $invoice = $order->invoice;

        $voucher = PaymentVoucherService::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => now()->toDateString(),
            'party_type' => Customer::class,
            'party_id' => $customer->id,
            'party_name' => $customer->customer_name,
            'amount' => 200,
            'bank_account_id' => AccountingService::accountFor('bank')?->id,
            'allocations' => [[
                'invoice_id' => $invoice->id,
                'amount' => 200,
            ]],
        ], $accountant);

        PaymentVoucherService::post($voucher, $admin);

        $summary = CustomerAccountService::summary($customer->fresh());

        $this->assertSame(500.0, $summary['total_invoiced']);
        $this->assertSame(200.0, $summary['total_paid']);
        $this->assertSame(300.0, $summary['total_pending']);
        $this->assertSame(1, $summary['invoices']->count());
        $this->assertSame(1, $summary['payments']->count());
        $this->assertSame(InvoiceStatus::PartiallyPaid, $summary['invoices']->first()->status);

        $html = (string) CustomerAccountService::renderSummaryHtml($customer);
        $this->assertStringContainsString($invoice->number, $html);
        $this->assertStringContainsString('300.00', $html);
    }

    public function test_deleting_staff_order_restores_stock_and_voids_invoice(): void
    {
        $accountant = User::factory()->accountant()->create();
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create(['name' => 'Delete Product', 'available_grammages' => [100]]);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 3,
                'price' => 100,
            ]],
        ], $accountant);

        $invoiceId = $order->invoice->id;
        $deliveryNoteId = $order->deliveryNote->id;

        OrderDeletionService::delete($order, $admin->id);

        $this->assertDatabaseMissing('orders', ['id' => $order->id]);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);
        $this->assertDatabaseHas('invoices', [
            'id' => $invoiceId,
            'status' => InvoiceStatus::Void->value,
            'balance' => 0,
        ]);
        $this->assertDatabaseMissing('delivery_notes', ['id' => $deliveryNoteId]);
        $this->assertSame(0, StockTransaction::where('reference_type', Order::class)->where('reference_id', $order->id)->count());
    }
}
