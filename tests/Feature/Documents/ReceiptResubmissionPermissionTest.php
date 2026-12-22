<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentKind;
use App\Enums\OrderStatus;
use App\Enums\StockTransferStatus;
use App\Enums\TrialOrderStatus;
use App\Filament\Resources\DocumentFingerprints\Pages\ManageDocumentFingerprints;
use App\Filament\Resources\TrialOrders\Pages\ListTrialOrders;
use App\Models\AgentStock;
use App\Models\DocumentFingerprint;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\StockTransfer;
use App\Models\TrialOrder;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\SalesRecordService;
use App\Services\TrialOrderService;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReceiptResubmissionPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    public function test_agent_without_permission_cannot_replace_a_rejected_sales_receipt(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'status' => 'rejected',
            'receipt_path' => 'receipts/sales-records/old.png',
        ]);

        $this->expectException(ValidationException::class);

        SalesRecordService::replaceReceipt($record, [
            'receipt_path' => 'receipts/sales-records/new.png',
        ], $agent->id);
    }

    public function test_permitted_agent_can_resubmit_a_rejected_sale_and_stock_is_reapplied(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => true,
        ]);

        AgentStock::query()->create([
            'user_id' => $agent->id,
            'product_name' => 'Resubmission Product',
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'agent_type' => 'community_sales_representative',
            'stock_source' => 'held',
            'status' => 'rejected',
            'rejection_reason' => 'Receipt is unreadable',
            'products' => [[
                'product_name' => 'Resubmission Product',
                'grammage' => 100,
                'quantity' => 2,
            ]],
            'receipt_path' => 'receipts/sales-records/old.png',
            'stock_deducted_at' => now()->subDay(),
        ]);

        SalesRecordService::replaceReceipt($record, [
            'receipt_path' => 'receipts/sales-records/new.png',
            'receipt_original_name' => 'corrected.png',
        ], $agent->id);

        $record->refresh();

        $this->assertSame('receipts/sales-records/new.png', $record->receipt_path);
        $this->assertSame('corrected.png', $record->receipt_original_name);
        $this->assertSame('pending', $record->status);
        $this->assertNull($record->rejection_reason);
        $this->assertNull($record->accountant_verified_at);
        $this->assertNotNull($record->stock_deducted_at);
        $this->assertSame(8, (int) AgentStock::query()->where('user_id', $agent->id)->value('quantity'));
    }

    public function test_approved_sales_receipts_remain_locked_even_with_permission(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => true,
        ]);

        $record = SalesRecord::factory()->approved()->create([
            'agent_id' => $agent->id,
            'receipt_path' => 'receipts/sales-records/old.png',
        ]);

        $this->expectException(ValidationException::class);

        SalesRecordService::replaceReceipt($record, [
            'receipt_path' => 'receipts/sales-records/new.png',
        ], $agent->id);
    }

    public function test_permitted_agent_can_resubmit_a_rejected_trial_order_receipt(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'can_resubmit_receipts' => true,
        ]);

        $order = TrialOrder::factory()->create([
            'agent_id' => $agent->id,
            'status' => TrialOrderStatus::Rejected,
            'accountant_notes' => 'Receipt missing',
            'accountant_verified_at' => now()->subHour(),
            'accountant_verified_by' => User::factory()->auditor()->create()->id,
            'receipt_path' => 'receipts/trial-orders/old.png',
        ]);

        app(TrialOrderService::class)->resubmitReceipt($order, [
            'receipt_path' => 'receipts/trial-orders/new.png',
            'receipt_original_name' => 'new-receipt.png',
        ], $agent);

        $order->refresh();

        $this->assertSame('receipts/trial-orders/new.png', $order->receipt_path);
        $this->assertSame(TrialOrderStatus::ReceiptUploaded, $order->status);
        $this->assertNull($order->accountant_notes);
        $this->assertNull($order->accountant_verified_at);
        $this->assertNull($order->accountant_verified_by);
    }

    public function test_warehouse_stock_request_is_reactivated_when_a_rejected_sale_is_resubmitted(): void
    {
        $agent = User::factory()->openMarket()->create([
            'can_resubmit_receipts' => true,
        ]);

        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'agent_type' => 'open_market',
            'stock_source' => 'warehouse',
            'stock_deducted_at' => null,
            'status' => 'rejected',
            'rejection_reason' => 'Receipt is unreadable',
            'receipt_path' => 'receipts/sales-records/warehouse-old.png',
        ]);

        $transfer = StockTransfer::query()->create([
            'to_agent_id' => $agent->id,
            'requested_by' => $agent->id,
            'sales_record_id' => $record->id,
            'status' => StockTransferStatus::Cancelled,
            'source_type' => 'sales_record',
            'rejection_reason' => 'Receipt is unreadable',
        ]);

        SalesRecordService::replaceReceipt($record, [
            'receipt_path' => 'receipts/sales-records/warehouse-new.png',
        ], $agent->id);

        $record->refresh();
        $transfer->refresh();

        $this->assertSame('pending', $record->status);
        $this->assertNull($record->stock_deducted_at);
        $this->assertSame(StockTransferStatus::Requested, $transfer->status);
        $this->assertNull($transfer->rejection_reason);
    }

    public function test_warehouse_inventory_is_rededucted_when_a_direct_sale_receipt_is_resubmitted(): void
    {
        $agent = User::factory()->warehouseManager()->create([
            'can_resubmit_receipts' => true,
        ]);
        $warehouse = Warehouse::factory()->create();
        $productType = ProductType::factory()->create([
            'name' => 'Direct Resubmission Product',
            'available_grammages' => [['grammage' => 100, 'carton_quantity' => 10]],
        ]);

        $inventory = Inventory::factory()->create([
            'warehouse_id' => $warehouse->id,
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 10,
        ]);

        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'agent_type' => 'warehouse_manager',
            'warehouse_id' => $warehouse->id,
            'stock_source' => 'warehouse',
            'stock_deducted_at' => now()->subDay(),
            'status' => 'rejected',
            'rejection_reason' => 'Receipt is unreadable',
            'products' => [[
                'product_name' => 'Direct Resubmission Product',
                'grammage' => 100,
                'quantity' => 2,
            ]],
            'receipt_path' => 'receipts/sales-records/direct-old.png',
        ]);

        SalesRecordService::replaceReceipt($record, [
            'receipt_path' => 'receipts/sales-records/direct-new.png',
        ], $agent->id);

        $record->refresh();

        $this->assertSame('pending', $record->status);
        $this->assertNotNull($record->stock_deducted_at);
        $this->assertSame(8, (int) $inventory->fresh()->quantity);
        $this->assertDatabaseHas('stock_transactions', [
            'type' => 'disbursed',
            'product_type_id' => $productType->id,
            'grammage' => 100,
            'quantity' => 2,
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function test_admin_can_allow_receipt_resubmission_from_the_upload_audit_page(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => false,
        ]);

        Storage::disk('s3')->put('receipts/sales-records/audit.png', 'audit-content');

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'receipt_path' => 'receipts/sales-records/audit.png',
        ]);

        $fingerprint = DocumentFingerprint::query()->firstOrFail();

        $this->actingAs($admin);

        Livewire::test(ManageDocumentFingerprints::class)
            ->callAction(TestAction::make('allowReceiptResubmission')->table($fingerprint))
            ->assertNotified('Receipt re-upload allowed');

        $this->assertTrue($agent->fresh()->can_resubmit_receipts);
    }

    public function test_permitted_agent_can_resubmit_a_rejected_credit_authorization(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => true,
        ]);

        AgentStock::query()->create([
            'user_id' => $agent->id,
            'product_name' => 'Credit Resubmission Product',
            'grammage' => 100,
            'quantity' => 4,
        ]);

        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'agent_type' => 'community_sales_representative',
            'stock_source' => 'held',
            'status' => 'rejected',
            'is_credit' => true,
            'credit_status' => 'pending_payment',
            'rejection_reason' => 'Credit authorization is invalid',
            'products' => [[
                'product_name' => 'Credit Resubmission Product',
                'grammage' => 100,
                'quantity' => 1,
            ]],
            'credit_authorization_path' => 'receipts/credit-authorizations/old.pdf',
            'stock_deducted_at' => now()->subDay(),
        ]);

        SalesRecordService::replaceCreditAuthorization($record, [
            'credit_authorization_path' => 'receipts/credit-authorizations/new.pdf',
            'credit_authorization_original_name' => 'new-authorization.pdf',
        ], $agent->id);

        $record->refresh();

        $this->assertSame('receipts/credit-authorizations/new.pdf', $record->credit_authorization_path);
        $this->assertSame('pending', $record->status);
        $this->assertNull($record->rejection_reason);
        $this->assertSame(3, (int) AgentStock::query()->where('user_id', $agent->id)->value('quantity'));
    }

    public function test_permitted_field_agent_sees_the_trial_order_resubmit_action(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'can_resubmit_receipts' => true,
        ]);

        $order = TrialOrder::factory()->create([
            'agent_id' => $agent->id,
            'status' => TrialOrderStatus::Rejected,
            'receipt_path' => 'receipts/trial-orders/old.png',
        ]);

        $this->actingAs($agent);

        Livewire::test(ListTrialOrders::class)
            ->assertTableActionVisible('resubmitReceipt', $order->id);
    }

    public function test_agent_without_permission_cannot_reuse_a_receipt_file_from_a_rejected_sale(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => false,
        ]);

        $firstPath = 'receipts/sales-records/first-blocked.png';
        $secondPath = 'receipts/sales-records/second-blocked.png';
        Storage::disk('s3')->put($firstPath, 'blocked-reuse-content');
        Storage::disk('s3')->put($secondPath, 'blocked-reuse-content');

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'status' => 'rejected',
            'receipt_path' => $firstPath,
        ]);

        $this->expectException(ValidationException::class);

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'status' => 'pending',
            'receipt_path' => $secondPath,
        ]);
    }

    public function test_permitted_agent_may_reuse_a_receipt_file_from_a_rejected_sale(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => true,
        ]);

        $firstPath = 'receipts/sales-records/first.png';
        $secondPath = 'receipts/sales-records/second.png';
        Storage::disk('s3')->put($firstPath, 'same-receipt-content');
        Storage::disk('s3')->put($secondPath, 'same-receipt-content');

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'status' => 'rejected',
            'receipt_path' => $firstPath,
        ]);

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'status' => 'pending',
            'receipt_path' => $secondPath,
        ]);

        $this->assertSame(2, DocumentFingerprint::query()->count());
        $this->assertNull(
            DocumentFingerprint::query()
                ->where('document_kind', DocumentKind::SalesReceipt->value)
                ->where('path', $secondPath)
                ->value('duplicate_key'),
        );
    }

    public function test_permitted_field_agent_may_reuse_a_receipt_file_from_a_rejected_trial_order(): void
    {
        $agent = User::factory()->fieldAgent()->create([
            'can_resubmit_receipts' => true,
        ]);

        $firstPath = 'receipts/trial-orders/first.png';
        $secondPath = 'receipts/trial-orders/second.png';
        Storage::disk('s3')->put($firstPath, 'same-trial-receipt-content');
        Storage::disk('s3')->put($secondPath, 'same-trial-receipt-content');

        TrialOrder::factory()->create([
            'agent_id' => $agent->id,
            'status' => TrialOrderStatus::Rejected,
            'receipt_path' => $firstPath,
        ]);

        TrialOrder::factory()->create([
            'agent_id' => $agent->id,
            'status' => TrialOrderStatus::ReceiptUploaded,
            'receipt_path' => $secondPath,
        ]);

        $this->assertSame(2, DocumentFingerprint::query()->count());
        $this->assertNull(
            DocumentFingerprint::query()
                ->where('document_kind', DocumentKind::TrialOrderReceipt->value)
                ->where('path', $secondPath)
                ->value('duplicate_key'),
        );
    }

    public function test_permitted_agent_may_reuse_a_payment_proof_from_a_rejected_order(): void
    {
        $agent = User::factory()->rep()->create([
            'can_resubmit_receipts' => true,
        ]);

        $firstPath = 'receipts/payment-proofs/first.png';
        $secondPath = 'receipts/payment-proofs/second.png';
        Storage::disk('s3')->put($firstPath, 'same-order-proof-content');
        Storage::disk('s3')->put($secondPath, 'same-order-proof-content');

        Order::factory()->create([
            'user_id' => $agent->id,
            'status' => OrderStatus::Pending,
            'requires_payment_verification' => true,
            'payment_rejection_reason' => 'Unreadable proof',
            'payment_proof_path' => $firstPath,
        ]);

        Order::factory()->create([
            'user_id' => $agent->id,
            'status' => OrderStatus::Pending,
            'requires_payment_verification' => true,
            'payment_proof_path' => $secondPath,
        ]);

        $this->assertSame(2, DocumentFingerprint::query()->count());
        $this->assertNull(
            DocumentFingerprint::query()
                ->where('document_kind', DocumentKind::OrderPaymentProof->value)
                ->where('path', $secondPath)
                ->value('duplicate_key'),
        );
    }

    public function test_permitted_agent_cannot_reuse_a_receipt_file_from_an_approved_sale(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create([
            'can_resubmit_receipts' => true,
        ]);

        $firstPath = 'receipts/sales-records/approved.png';
        $secondPath = 'receipts/sales-records/reused.png';
        Storage::disk('s3')->put($firstPath, 'approved-receipt-content');
        Storage::disk('s3')->put($secondPath, 'approved-receipt-content');

        SalesRecord::factory()->approved()->create([
            'agent_id' => $agent->id,
            'receipt_path' => $firstPath,
        ]);

        $this->expectException(ValidationException::class);

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'status' => 'pending',
            'receipt_path' => $secondPath,
        ]);
    }
}
