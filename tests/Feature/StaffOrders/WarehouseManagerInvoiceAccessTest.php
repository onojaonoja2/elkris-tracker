<?php

namespace Tests\Feature\StaffOrders;

use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InvoiceService;
use App\Services\StaffOrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class WarehouseManagerInvoiceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_warehouse_manager_can_view_invoice_for_order_they_raised(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $order = $this->raiseStaffOrder($manager);

        $this->actingAs($manager);

        $this->assertTrue(InvoiceResource::canAccess());
        $this->assertTrue(InvoiceResource::canView($order->invoice));

        $this->get(InvoiceResource::getUrl('index'))
            ->assertOk();

        $this->get(InvoiceResource::getUrl('view', ['record' => $order->invoice->id]))
            ->assertOk()
            ->assertSee($order->invoice->number);

        Livewire::test(ViewInvoice::class, ['record' => $order->invoice->id])
            ->assertSuccessful()
            ->assertActionHidden('edit')
            ->assertActionHidden('approve')
            ->assertActionHidden('void');
    }

    public function test_non_central_warehouse_manager_cannot_view_another_users_invoice(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $accountant = User::factory()->accountant()->create();
        $otherOrder = $this->raiseStaffOrder($accountant);

        $this->actingAs($manager);

        $this->assertFalse(InvoiceResource::canView($otherOrder->invoice));

        $this->get(InvoiceResource::getUrl('view', ['record' => $otherOrder->invoice->id]))
            ->assertNotFound();
    }

    public function test_central_warehouse_manager_can_view_invoices_for_other_users_orders(): void
    {
        $centralManager = User::factory()->warehouseManager()->create();
        Warehouse::factory()->create([
            'type' => 'central',
            'manager_id' => $centralManager->id,
        ]);

        $accountant = User::factory()->accountant()->create();
        $otherOrder = $this->raiseStaffOrder($accountant);

        $this->actingAs($centralManager);

        $this->assertTrue(InvoiceResource::canView($otherOrder->invoice));

        $this->get(InvoiceResource::getUrl('view', ['record' => $otherOrder->invoice->id]))
            ->assertOk();
    }

    public function test_warehouse_manager_invoice_list_is_scoped_to_their_visible_orders(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $accountant = User::factory()->accountant()->create();

        $ownOrder = $this->raiseStaffOrder($manager);
        $otherOrder = $this->raiseStaffOrder($accountant);

        $admin = User::factory()->admin()->create();
        $purchaseInvoice = InvoiceService::create([
            'type' => 'purchase',
            'vendor_name' => 'Supplier Ltd',
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Purchase item',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $this->actingAs($manager);

        $visibleIds = InvoiceResource::getEloquentQuery()->pluck('id')->all();

        $this->assertContains($ownOrder->invoice->id, $visibleIds);
        $this->assertNotContains($otherOrder->invoice->id, $visibleIds);
        $this->assertNotContains($purchaseInvoice->id, $visibleIds);

        Livewire::test(ListInvoices::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$ownOrder->invoice])
            ->assertCanNotSeeTableRecords([$otherOrder->invoice, $purchaseInvoice])
            ->assertActionHidden('create')
            ->assertTableActionHidden('edit', $ownOrder->invoice)
            ->assertTableActionHidden('delete', $ownOrder->invoice)
            ->assertTableActionHidden('approve', $ownOrder->invoice)
            ->assertTableActionHidden('flag', $ownOrder->invoice);
    }

    public function test_central_warehouse_manager_invoice_list_includes_all_order_invoices_only(): void
    {
        $centralManager = User::factory()->warehouseManager()->create();
        Warehouse::factory()->create([
            'type' => 'central',
            'manager_id' => $centralManager->id,
        ]);

        $accountant = User::factory()->accountant()->create();
        $otherOrder = $this->raiseStaffOrder($accountant);

        $admin = User::factory()->admin()->create();
        $purchaseInvoice = InvoiceService::create([
            'type' => 'purchase',
            'vendor_name' => 'Supplier Ltd',
            'invoice_date' => now()->toDateString(),
            'lines' => [[
                'description' => 'Purchase item',
                'quantity' => 1,
                'unit_price' => 100,
                'discount' => 0,
                'tax_rate' => 0,
            ]],
        ], $admin);

        $this->actingAs($centralManager);

        $visibleIds = InvoiceResource::getEloquentQuery()->pluck('id')->all();

        $this->assertContains($otherOrder->invoice->id, $visibleIds);
        $this->assertNotContains($purchaseInvoice->id, $visibleIds);

        Livewire::test(ListInvoices::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$otherOrder->invoice])
            ->assertCanNotSeeTableRecords([$purchaseInvoice])
            ->assertActionHidden('create');
    }

    public function test_warehouse_manager_cannot_create_edit_or_delete_invoices(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $order = $this->raiseStaffOrder($manager);

        $this->actingAs($manager);

        $this->assertFalse(InvoiceResource::canCreate());
        $this->assertFalse(InvoiceResource::canEdit($order->invoice));
        $this->assertFalse(InvoiceResource::canDelete($order->invoice));

        $this->get(InvoiceResource::getUrl('edit', ['record' => $order->invoice->id]))
            ->assertForbidden();
    }

    public function test_non_finance_non_warehouse_roles_still_cannot_view_invoices(): void
    {
        $manager = User::factory()->warehouseManager()->create();
        $order = $this->raiseStaffOrder($manager);

        $this->actingAs(User::factory()->rep()->create());

        $this->assertFalse(InvoiceResource::canAccess());
        $this->assertFalse(InvoiceResource::canViewAny());
        $this->assertFalse(InvoiceResource::canView($order->invoice));

        $this->get(InvoiceResource::getUrl('index'))
            ->assertForbidden();

        $this->get(InvoiceResource::getUrl('view', ['record' => $order->invoice->id]))
            ->assertNotFound();
    }

    private function raiseStaffOrder(User $actor): Order
    {
        $customer = Customer::factory()->create();
        $warehouse = Warehouse::factory()->create(['is_active' => true]);
        $productType = ProductType::factory()->create([
            'name' => 'Invoice Access Product '.Str::uuid(),
            'available_grammages' => [100],
        ]);

        return StaffOrderService::create([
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
        ], $actor);
    }
}
