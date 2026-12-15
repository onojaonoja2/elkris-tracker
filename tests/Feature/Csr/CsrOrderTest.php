<?php

namespace Tests\Feature\Csr;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductType;
use App\Models\Region;
use App\Models\State;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CsrOrderService;
use App\Services\OrderAssignmentService;
use App\Services\OrderPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CsrOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $csr;

    private ProductType $productType;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');

        $this->csr = User::factory()->communitySalesRepresentative()->create();
        $this->customer = Customer::factory()->create([
            'customer_name' => 'Remote Order Customer',
            'phone_number' => '08031234567',
        ]);

        $this->productType = ProductType::factory()->create([
            'name' => 'Ora Herbal Mix',
            'available_grammages' => [
                ['grammage' => 100, 'carton_quantity' => 10, 'visibility' => 'all'],
            ],
        ]);

        $priceList = PriceList::factory()->default()->create();

        PriceListItem::factory()->create([
            'price_list_id' => $priceList->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'unit_price' => 500,
            'carton_price' => 4500,
        ]);

        AgentStock::factory()->create([
            'user_id' => $this->csr->id,
            'product_type_id' => $this->productType->id,
            'product_name' => $this->productType->name,
            'grammage' => 100,
            'quantity' => 100,
        ]);
    }

    public function test_a_csr_can_place_a_remote_order_with_a_payment_proof(): void
    {
        $order = CsrOrderService::create($this->orderPayload(), $this->csr);

        $this->assertSame($this->customer->id, $order->customer_id);
        $this->assertSame($this->csr->id, $order->user_id);
        $this->assertSame($this->csr->id, $order->assigned_to);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(AssignmentStatus::Accepted, $order->assignment_status);
        $this->assertTrue($order->requires_payment_verification);
        $this->assertTrue($order->hasPaymentProof());
        $this->assertSame(10500.0, (float) $order->total_price);

        $line = $order->products()->firstOrFail();

        $this->assertSame(23, $line->quantity);
        $this->assertSame(2, $line->cartons);
        $this->assertSame(3, $line->pieces);
        $this->assertSame(10, $line->carton_quantity);
        $this->assertSame(500.0, (float) $line->price);
        $this->assertSame(4500.0, (float) $line->carton_price);
    }

    public function test_a_new_csr_customer_gets_the_selected_state(): void
    {
        $region = Region::create(['name' => 'South West', 'code' => 'SW']);
        $state = State::create([
            'name' => 'Lagos',
            'code' => 'NG-LA',
            'region_id' => $region->id,
        ]);

        $payload = $this->orderPayload();
        unset($payload['customer_id']);
        $payload['customer_name'] = 'New CSR Customer';
        $payload['customer_phone'] = '08099999997';
        $payload['customer_state_id'] = $state->id;

        $order = CsrOrderService::create($payload, $this->csr);

        $this->assertDatabaseHas('customers', [
            'id' => $order->customer_id,
            'customer_name' => 'New CSR Customer',
            'state_id' => $state->id,
            'state' => 'Lagos',
        ]);
    }

    public function test_the_system_price_is_used_instead_of_a_tampered_client_price(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['price'] = 1;

        $order = CsrOrderService::create($payload, $this->csr);

        $this->assertSame(500.0, (float) $order->products()->firstOrFail()->price);
        $this->assertSame(10500.0, (float) $order->total_price);
    }

    public function test_a_payment_proof_is_required_to_place_a_remote_order(): void
    {
        $payload = $this->orderPayload();
        $payload['payment_proof_path'] = null;

        $this->expectException(ValidationException::class);

        CsrOrderService::create($payload, $this->csr);
    }

    public function test_a_csr_cannot_order_a_grammage_hidden_from_agents(): void
    {
        $hiddenProduct = ProductType::factory()->create([
            'available_grammages' => [
                ['grammage' => 200, 'carton_quantity' => 10, 'visibility' => 'warehouses'],
            ],
        ]);

        $payload = $this->orderPayload();
        $payload['items'] = [[
            'product_type_id' => $hiddenProduct->id,
            'grammage' => 200,
            'cartons' => 1,
            'pieces' => 0,
            'price' => 500,
        ]];

        $this->expectException(ValidationException::class);

        CsrOrderService::create($payload, $this->csr);
    }

    public function test_a_csr_cannot_order_more_stock_than_they_hold(): void
    {
        $payload = $this->orderPayload();
        $payload['items'][0]['cartons'] = 20;

        $this->expectException(ValidationException::class);

        CsrOrderService::create($payload, $this->csr);
    }

    public function test_delivery_is_blocked_until_finance_verifies_the_payment(): void
    {
        $order = CsrOrderService::create($this->orderPayload(), $this->csr);

        try {
            OrderAssignmentService::confirmDeliveryByCsr($order);
            $this->fail('Delivery should not be allowed before payment verification.');
        } catch (ValidationException) {
            $this->assertSame(100, AgentStock::where('user_id', $this->csr->id)->sum('quantity'));
        }

        $accountant = User::factory()->accountant()->create();
        OrderPaymentService::verify($order, $accountant);

        $order->refresh();

        $this->assertTrue($order->hasVerifiedPayment());
        $this->assertSame($accountant->id, $order->payment_verified_by);
        $this->assertSame(OrderStatus::Assigned, $order->status);

        OrderAssignmentService::confirmDeliveryByCsr($order);

        $order->refresh();

        $this->assertSame(OrderStatus::Delivered, $order->status);
        $this->assertSame(77, AgentStock::where('user_id', $this->csr->id)->sum('quantity'));
    }

    public function test_finance_can_reject_a_payment_proof(): void
    {
        $order = CsrOrderService::create($this->orderPayload(), $this->csr);
        $accountant = User::factory()->accountant()->create();

        OrderPaymentService::reject($order, $accountant, 'Receipt is not legible.');

        $order->refresh();

        $this->assertFalse($order->hasVerifiedPayment());
        $this->assertSame('Receipt is not legible.', $order->payment_rejection_reason);
    }

    public function test_non_finance_users_cannot_verify_payments(): void
    {
        $order = CsrOrderService::create($this->orderPayload(), $this->csr);
        $sales = User::factory()->sales()->create();

        $this->expectException(ValidationException::class);

        OrderPaymentService::verify($order, $sales);
    }

    public function test_a_warehouse_order_is_routed_for_fulfilment_after_verification(): void
    {
        $warehouse = Warehouse::factory()->create();
        Inventory::factory()->create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $this->productType->id,
            'grammage' => 100,
            'quantity' => 500,
        ]);

        $payload = $this->orderPayload();
        $payload['stock_source'] = 'warehouse';
        $payload['warehouse_id'] = $warehouse->id;

        $order = CsrOrderService::create($payload, $this->csr);
        $accountant = User::factory()->accountant()->create();

        OrderPaymentService::verify($order, $accountant);

        $order->refresh();

        $this->assertSame(OrderStatus::Assigned, $order->status);
        $this->assertSame($warehouse->id, $order->warehouse_id);
        $this->assertTrue($order->hasVerifiedPayment());

        $this->assertDatabaseHas('stock_transfers', [
            'order_id' => $order->id,
            'from_warehouse_id' => $warehouse->id,
            'to_agent_id' => $this->csr->id,
            'source_type' => 'sales_order',
            'status' => 'requested',
        ]);
    }

    public function test_csr_order_uses_the_selected_price_tier(): void
    {
        $accountant = User::factory()->accountant()->create();
        $this->actingAs($accountant);

        PriceListItem::query()->firstOrFail()->update([
            'wholesale_piece_price' => 450,
            'wholesale_carton_price' => 4000,
            'staff_piece_price' => 400,
            'staff_carton_price' => 3600,
        ]);

        $payload = $this->orderPayload();
        $payload['price_tier'] = 'staff';

        $order = CsrOrderService::create($payload, $this->csr);
        $line = $order->products()->firstOrFail();

        $this->assertSame('staff', $line->price_tier);
        $this->assertSame(400.0, (float) $line->price);
        $this->assertSame(3600.0, (float) $line->carton_price);
        $this->assertSame(8400.0, (float) $order->total_price);
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(): array
    {
        return [
            'customer_id' => $this->customer->id,
            'delivery_details' => '12 Marina Road, Lagos',
            'items' => [[
                'product_type_id' => $this->productType->id,
                'grammage' => 100,
                'cartons' => 2,
                'pieces' => 3,
                'price' => 500,
            ]],
            'stock_source' => 'held',
            'preferred_payment_option' => 'bank_transfer',
            'payment_proof_path' => 'receipts/payment-proofs/receipt.jpg',
        ];
    }
}
