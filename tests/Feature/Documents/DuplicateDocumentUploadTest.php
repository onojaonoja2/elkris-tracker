<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentKind;
use App\Models\DocumentFingerprint;
use App\Models\Order;
use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DuplicateDocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    private function agent(): User
    {
        return User::factory()->communitySalesRepresentative()->create();
    }

    private function putFile(string $path, string $content): string
    {
        Storage::disk('s3')->put($path, $content);

        return $path;
    }

    public function test_same_file_cannot_be_uploaded_to_two_sales_records_by_the_same_agent(): void
    {
        $agent = $this->agent();
        $firstPath = $this->putFile('receipts/sales-records/first.png', 'same-receipt-content');
        $secondPath = $this->putFile('receipts/sales-records/second.png', 'same-receipt-content');

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'receipt_path' => $firstPath,
        ]);

        try {
            SalesRecord::factory()->create([
                'agent_id' => $agent->id,
                'receipt_path' => $secondPath,
            ]);

            $this->fail('Expected a duplicate upload validation exception.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('receipt_path', $exception->errors());
            $this->assertStringContainsString('Sales Record', $exception->errors()['receipt_path'][0]);
        }

        $this->assertSame(1, DocumentFingerprint::query()->count());
    }

    public function test_same_file_is_blocked_even_when_the_filename_changes(): void
    {
        $agent = $this->agent();
        $firstPath = $this->putFile('receipts/sales-records/original.png', 'identical-bytes');
        $secondPath = $this->putFile('receipts/sales-records/renamed.png', 'identical-bytes');

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'receipt_path' => $firstPath,
        ]);

        $this->expectException(ValidationException::class);

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'receipt_path' => $secondPath,
        ]);
    }

    public function test_same_file_can_be_reuploaded_to_the_same_record(): void
    {
        $agent = $this->agent();
        $firstPath = $this->putFile('receipts/sales-records/first.png', 'same-record-content');
        $replacementPath = $this->putFile('receipts/sales-records/replacement.png', 'same-record-content');

        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'receipt_path' => $firstPath,
        ]);

        $record->update(['receipt_path' => $replacementPath]);

        $record->refresh();

        $this->assertSame($replacementPath, $record->receipt_path);
        $this->assertSame(1, DocumentFingerprint::query()->count());
        $this->assertSame($replacementPath, $record->documentFingerprints()->first()->path);
    }

    public function test_different_agents_may_upload_the_same_file(): void
    {
        $firstAgent = $this->agent();
        $secondAgent = $this->agent();
        $firstPath = $this->putFile('receipts/sales-records/first.png', 'shared-bank-slip');
        $secondPath = $this->putFile('receipts/sales-records/second.png', 'shared-bank-slip');

        SalesRecord::factory()->create([
            'agent_id' => $firstAgent->id,
            'receipt_path' => $firstPath,
        ]);

        SalesRecord::factory()->create([
            'agent_id' => $secondAgent->id,
            'receipt_path' => $secondPath,
        ]);

        $this->assertSame(2, DocumentFingerprint::query()->count());
    }

    public function test_same_file_cannot_be_reused_between_an_order_and_a_sale_for_the_same_agent(): void
    {
        $agent = $this->agent();
        $proofPath = $this->putFile('receipts/payment-proofs/proof.png', 'cross-record-proof');
        $saleReceiptPath = $this->putFile('receipts/sales-records/receipt.png', 'cross-record-proof');

        Order::factory()->create([
            'user_id' => $agent->id,
            'assigned_to' => null,
            'payment_proof_path' => $proofPath,
        ]);

        $this->expectException(ValidationException::class);

        SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'receipt_path' => $saleReceiptPath,
        ]);
    }

    public function test_legacy_duplicates_may_coexist_but_new_uploads_cannot_reuse_them(): void
    {
        $agent = $this->agent();
        $content = 'legacy-duplicate-content';
        $hash = hash('sha256', $content);
        $legacyPathOne = $this->putFile('receipts/sales-records/legacy-1.png', $content);
        $legacyPathTwo = $this->putFile('receipts/sales-records/legacy-2.png', $content);
        $newPath = $this->putFile('receipts/sales-records/new.png', $content);

        $legacyOne = SalesRecord::factory()->create(['agent_id' => $agent->id]);
        $legacyTwo = SalesRecord::factory()->create(['agent_id' => $agent->id]);

        DocumentFingerprint::query()->create([
            'documentable_type' => $legacyOne->getMorphClass(),
            'documentable_id' => $legacyOne->id,
            'document_kind' => DocumentKind::SalesReceipt,
            'owner_id' => $agent->id,
            'uploaded_by' => $agent->id,
            'disk' => 's3',
            'path' => $legacyPathOne,
            'original_name' => 'legacy-1.png',
            'sha256' => $hash,
            'is_legacy' => true,
        ]);

        DocumentFingerprint::query()->create([
            'documentable_type' => $legacyTwo->getMorphClass(),
            'documentable_id' => $legacyTwo->id,
            'document_kind' => DocumentKind::SalesReceipt,
            'owner_id' => $agent->id,
            'uploaded_by' => $agent->id,
            'disk' => 's3',
            'path' => $legacyPathTwo,
            'original_name' => 'legacy-2.png',
            'sha256' => $hash,
            'is_legacy' => true,
        ]);

        $this->assertSame(2, DocumentFingerprint::query()->count());
        $this->assertSame(2, DocumentFingerprint::query()->whereNull('duplicate_key')->count());

        try {
            SalesRecord::factory()->create([
                'agent_id' => $agent->id,
                'receipt_path' => $newPath,
            ]);

            $this->fail('Expected a legacy duplicate to block the new upload.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('receipt_path', $exception->errors());
        }
    }

    public function test_pdf_and_image_files_are_both_fingerprinted(): void
    {
        $agent = $this->agent();
        $pdfPath = $this->putFile('receipts/credit-authorizations/auth.pdf', '%PDF-1.4 unique-pdf-content');
        $imagePath = $this->putFile('receipts/sales-records/receipt.png', 'unique-image-content');

        $record = SalesRecord::factory()->create([
            'agent_id' => $agent->id,
            'credit_authorization_path' => $pdfPath,
            'is_credit' => true,
            'credit_status' => 'pending_payment',
        ]);

        $record->update(['receipt_path' => $imagePath]);

        $this->assertSame(2, $record->documentFingerprints()->count());
        $this->assertTrue($record->documentFingerprints()->where('document_kind', DocumentKind::SalesCreditAuthorization->value)->exists());
        $this->assertTrue($record->documentFingerprints()->where('document_kind', DocumentKind::SalesReceipt->value)->exists());
    }
}
