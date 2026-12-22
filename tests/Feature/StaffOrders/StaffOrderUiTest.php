<?php

namespace Tests\Feature\StaffOrders;

use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PaymentVoucher;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StaffOrderService;
use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StaffOrderUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_accountant_can_submit_create_order_action_from_orders_page(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'UI Order Product', 'available_grammages' => [100]]);

        Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $this->actingAs($accountant);

        $component = Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->mountAction(TestAction::make('createStaffOrder')->table());

        $items = $component->get('mountedActions.0.data.items');
        $itemKey = array_key_first($items);

        $component
            ->set('mountedActions.0.data.customer_id', $customer->id)
            ->set('mountedActions.0.data.warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.price_tier', 'retail')
            ->set("mountedActions.0.data.items.{$itemKey}.product_name", $productType->name)
            ->set("mountedActions.0.data.items.{$itemKey}.product_type_id", $productType->id)
            ->set("mountedActions.0.data.items.{$itemKey}.price_tier", 'retail')
            ->set("mountedActions.0.data.items.{$itemKey}.grammage", 100)
            ->set("mountedActions.0.data.items.{$itemKey}.cartons", 0)
            ->set("mountedActions.0.data.items.{$itemKey}.pieces", 2)
            ->set("mountedActions.0.data.items.{$itemKey}.quantity", 2)
            ->set("mountedActions.0.data.items.{$itemKey}.price", 50)
            ->set("mountedActions.0.data.items.{$itemKey}.carton_quantity", 1)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::query()->firstOrFail();

        $this->assertTrue($order->isStaffRaised());
        $this->assertSame($customer->id, $order->customer_id);
        $this->assertDatabaseHas('inventories', [
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 8,
        ]);
        $this->assertNotNull($order->invoice);
        $this->assertNotNull($order->deliveryNote);
    }

    public function test_accountant_can_submit_carton_order_without_unit_price_and_unit_price_is_derived(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create([
            'name' => 'Carton Form Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10],
            ],
        ]);

        $this->actingAs($accountant);

        $component = Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->mountAction(TestAction::make('createStaffOrder')->table());

        $items = $component->get('mountedActions.0.data.items');
        $itemKey = array_key_first($items);

        $component
            ->set('mountedActions.0.data.customer_id', $customer->id)
            ->set('mountedActions.0.data.warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.price_tier', 'retail')
            ->set("mountedActions.0.data.items.{$itemKey}.product_name", $productType->name)
            ->set("mountedActions.0.data.items.{$itemKey}.product_type_id", $productType->id)
            ->set("mountedActions.0.data.items.{$itemKey}.price_tier", 'retail')
            ->set("mountedActions.0.data.items.{$itemKey}.grammage", 100)
            ->set("mountedActions.0.data.items.{$itemKey}.carton_quantity", 10)
            ->set("mountedActions.0.data.items.{$itemKey}.cartons", 2)
            ->set("mountedActions.0.data.items.{$itemKey}.pieces", 0)
            ->set("mountedActions.0.data.items.{$itemKey}.quantity", 20)
            ->set("mountedActions.0.data.items.{$itemKey}.price", null)
            ->set("mountedActions.0.data.items.{$itemKey}.carton_price", 1000)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::query()->firstOrFail();
        $product = $order->products()->firstOrFail();

        $this->assertSame(100.0, (float) $product->price);
        $this->assertSame(2000.0, (float) $order->total_price);
    }

    public function test_create_order_modal_auto_fills_customer_account_information(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Summary Product', 'available_grammages' => [100]]);

        $order = StaffOrderService::create([
            'customer_id' => $customer->id,
            'warehouse_id' => $warehouse->id,
            'items' => [[
                'product_type_id' => $productType->id,
                'product_name' => $productType->name,
                'grammage' => 100,
                'cartons' => 0,
                'pieces' => 1,
                'price' => 150,
            ]],
        ], $accountant);

        $this->actingAs($accountant);

        Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->mountAction(TestAction::make('createStaffOrder')->table())
            ->set('mountedActions.0.data.customer_id', $customer->id)
            ->assertSee($order->invoice->number)
            ->assertSee('Pending');
    }

    public function test_warehouse_manager_can_access_orders_page_and_see_create_order_action(): void
    {
        $warehouseManager = User::factory()->warehouseManager()->create();

        $this->actingAs($warehouseManager);

        Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->assertActionVisible(TestAction::make('createStaffOrder')->table());
    }

    public function test_warehouse_manager_can_enter_a_carton_price_in_the_staff_order_form(): void
    {
        $warehouseManager = User::factory()->warehouseManager()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create([
            'name' => 'Warehouse Carton Price Product',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10],
            ],
        ]);

        $this->actingAs($warehouseManager);

        $component = Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->mountAction(TestAction::make('createStaffOrder')->table());

        $items = $component->get('mountedActions.0.data.items');
        $itemKey = array_key_first($items);

        $component
            ->set('mountedActions.0.data.customer_id', $customer->id)
            ->set('mountedActions.0.data.warehouse_id', $warehouse->id)
            ->set('mountedActions.0.data.price_tier', 'retail')
            ->set("mountedActions.0.data.items.{$itemKey}.product_name", $productType->name)
            ->set("mountedActions.0.data.items.{$itemKey}.product_type_id", $productType->id)
            ->set("mountedActions.0.data.items.{$itemKey}.price_tier", 'retail')
            ->set("mountedActions.0.data.items.{$itemKey}.grammage", 100)
            ->set("mountedActions.0.data.items.{$itemKey}.carton_quantity", 10)
            ->set("mountedActions.0.data.items.{$itemKey}.cartons", 1)
            ->set("mountedActions.0.data.items.{$itemKey}.pieces", 0)
            ->set("mountedActions.0.data.items.{$itemKey}.quantity", 10)
            ->set("mountedActions.0.data.items.{$itemKey}.price", 50)
            ->set("mountedActions.0.data.items.{$itemKey}.carton_price", 400)
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $order = Order::query()->firstOrFail();
        $product = $order->products()->firstOrFail();

        $this->assertSame('400.00', $product->carton_price);
        $this->assertSame(400.0, (float) $order->total_price);
    }

    public function test_central_warehouse_manager_can_view_all_orders_including_other_users_old_orders(): void
    {
        $centralManager = User::factory()->warehouseManager()->create();
        Warehouse::factory()->create([
            'type' => 'central',
            'manager_id' => $centralManager->id,
        ]);

        $otherOrder = Order::factory()->create([
            'user_id' => User::factory()->accountant()->create()->id,
            'created_at' => now()->subDays(3),
        ]);
        $ownOrder = Order::factory()->create([
            'user_id' => $centralManager->id,
            'created_at' => now()->subDays(2),
        ]);

        $this->actingAs($centralManager);

        $this->assertTrue($centralManager->canViewAllOrders());
        $this->assertSame(2, OrderResource::getEloquentQuery()->count());

        Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$otherOrder, $ownOrder]);
    }

    public function test_non_central_warehouse_manager_only_sees_their_own_orders(): void
    {
        $warehouseManager = User::factory()->warehouseManager()->create();
        Warehouse::factory()->create([
            'type' => 'state',
            'manager_id' => $warehouseManager->id,
        ]);

        $otherOrder = Order::factory()->create([
            'user_id' => User::factory()->accountant()->create()->id,
        ]);
        $ownOrder = Order::factory()->create([
            'user_id' => $warehouseManager->id,
        ]);

        $this->actingAs($warehouseManager);

        $this->assertFalse($warehouseManager->canViewAllOrders());
        $this->assertFalse(OrderResource::getEloquentQuery()->whereKey($otherOrder->id)->exists());
        $this->assertTrue(OrderResource::getEloquentQuery()->whereKey($ownOrder->id)->exists());
    }

    public function test_confirm_delivery_modal_records_partial_payment_and_fulfills_order(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Confirm Modal Product', 'available_grammages' => [100]]);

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

        $this->actingAs($accountant);

        Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->mountTableAction('confirmStaffDelivery', $order->id)
            ->assertMountedActionModalSee('Confirm Fulfilment & Payment')
            ->setTableActionData([
                'payment_status' => 'partial',
                'amount_paid' => 200,
                'payment_method' => 'cash',
                'payment_date' => now()->toDateString(),
                'reference' => 'UI-PART-1',
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $order->refresh();
        $invoice = $order->invoice->fresh();

        $this->assertSame('delivered', $order->status->value);
        $this->assertSame('partially_paid', $invoice->status->value);
        $this->assertSame(200.0, (float) $invoice->amount_paid);
        $this->assertSame(300.0, (float) $invoice->balance);
    }

    public function test_confirm_delivery_modal_offers_no_payment_and_fulfills_order_without_voucher(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'No Payment Modal Product', 'available_grammages' => [100]]);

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

        $this->actingAs($accountant);

        Livewire::test(ManageOrders::class)
            ->assertSuccessful()
            ->mountTableAction('confirmStaffDelivery', $order->id)
            ->assertMountedActionModalSee('No Payment')
            ->setTableActionData([
                'payment_status' => 'no_payment',
            ])
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $order->refresh();
        $invoice = $order->invoice->fresh();

        $this->assertSame('delivered', $order->status->value);
        $this->assertSame('delivered', $order->deliveryNote->status);
        $this->assertSame('posted', $invoice->status->value);
        $this->assertSame(0.0, (float) $invoice->amount_paid);
        $this->assertSame(300.0, (float) $invoice->balance);
        $this->assertSame(0, PaymentVoucher::query()->where('party_id', $customer->id)->count());
    }

    public function test_warehouse_manager_cannot_see_existing_orders_they_did_not_create(): void
    {
        $warehouseManager = User::factory()->warehouseManager()->create();
        $otherOrder = Order::factory()->create();

        $this->actingAs($warehouseManager);

        $this->assertFalse(OrderResource::getEloquentQuery()->whereKey($otherOrder->id)->exists());
    }

    public function test_invoice_flag_and_resolve_actions_are_available_on_invoices_page(): void
    {
        $accountant = User::factory()->accountant()->create();
        $generalAccountant = User::factory()->generalAccountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'Flag UI Product', 'available_grammages' => [100]]);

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

        $this->actingAs($accountant);

        Livewire::test(ListInvoices::class)
            ->assertSuccessful()
            ->callTableAction('flag', $invoice->id, ['flag_reason' => 'Needs review'])
            ->assertHasNoTableActionErrors();

        $invoice->refresh();
        $this->assertTrue($invoice->isFlagged());

        $this->actingAs($generalAccountant);

        Livewire::test(ListInvoices::class)
            ->assertSuccessful()
            ->callTableAction('resolveFlag', $invoice->id, ['flag_resolution_notes' => 'Cleared'])
            ->assertHasNoTableActionErrors();

        $invoice->refresh();
        $this->assertFalse($invoice->isFlagged());
        $this->assertSame('Cleared', $invoice->flag_resolution_notes);
    }

    public function test_order_delivery_note_pdf_renders(): void
    {
        $accountant = User::factory()->accountant()->create();
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create(['name' => 'PDF Product', 'available_grammages' => [100]]);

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

        $order->load(['products', 'customer', 'deliveryNote.warehouse', 'deliveryNote.issuer']);

        $pdf = Pdf::loadView('pdf.order-delivery-note', [
            'deliveryNote' => $order->deliveryNote,
            'generatedAt' => now(),
        ])->output();

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_customer_edit_page_renders_accounting_section(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Customer::factory()->create();

        $this->actingAs($admin);

        Livewire::test(EditCustomer::class, ['record' => $customer->getKey()])
            ->assertSuccessful()
            ->assertSee('Customer Accounting');
    }
}
