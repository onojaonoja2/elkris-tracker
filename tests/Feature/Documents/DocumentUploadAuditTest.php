<?php

namespace Tests\Feature\Documents;

use App\Enums\DocumentKind;
use App\Filament\Resources\DocumentFingerprints\Pages\ManageDocumentFingerprints;
use App\Models\DocumentFingerprint;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\DocumentFingerprintService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class DocumentUploadAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('s3');
    }

    public function test_admin_can_allow_a_pending_legacy_upload(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();
        $record = SalesRecord::factory()->create(['agent_id' => $agent->id]);

        $fingerprint = DocumentFingerprint::query()->create([
            'documentable_type' => $record->getMorphClass(),
            'documentable_id' => $record->id,
            'document_kind' => DocumentKind::SalesReceipt,
            'owner_id' => $agent->id,
            'uploaded_by' => $agent->id,
            'disk' => 's3',
            'path' => 'receipts/sales-records/legacy.png',
            'sha256' => hash('sha256', 'legacy-content'),
            'is_legacy' => true,
        ]);

        $this->actingAs($admin);

        Livewire::test(ManageDocumentFingerprints::class)
            ->callTableAction('allowLegacy', $fingerprint)
            ->assertNotified();

        $fingerprint->refresh();

        $this->assertSame($admin->id, $fingerprint->legacy_approved_by);
        $this->assertNotNull($fingerprint->legacy_approved_at);
        $this->assertNull($fingerprint->duplicate_key);
    }

    public function test_non_admin_cannot_open_the_upload_audit(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager);

        $this->assertFalse(ManageDocumentFingerprints::canAccess());
    }

    public function test_audit_command_commits_legacy_fingerprints_and_marks_enforcement_started(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();

        Storage::disk('s3')->put('receipts/sales-records/one.png', 'legacy-command-content');
        Storage::disk('s3')->put('receipts/sales-records/two.png', 'legacy-command-content');

        $first = SalesRecord::factory()->create(['agent_id' => $agent->id]);
        $first->updateQuietly(['receipt_path' => 'receipts/sales-records/one.png']);

        $second = SalesRecord::factory()->create(['agent_id' => $agent->id]);
        $second->updateQuietly(['receipt_path' => 'receipts/sales-records/two.png']);

        $reportPath = storage_path('app/test-document-audit-report.csv');

        $this->artisan('documents:audit', [
            '--commit' => true,
            '--allow-existing-conflicts' => true,
            '--actor' => $admin->email,
            '--report' => $reportPath,
        ])->assertExitCode(0);

        $this->assertSame(2, DocumentFingerprint::query()->count());
        $this->assertSame(2, DocumentFingerprint::query()->where('is_legacy', true)->count());
        $this->assertSame(2, DocumentFingerprint::query()->whereNotNull('legacy_approved_at')->count());
        $this->assertSame(2, DocumentFingerprint::query()->whereNull('duplicate_key')->count());
        $this->assertNotNull(DocumentFingerprintService::enforcementStartedAt());
        $this->assertFileExists($reportPath);

        $report = File::get($reportPath);
        $this->assertStringContainsString('duplicate', $report);

        File::delete($reportPath);
    }

    public function test_audit_command_keeps_legacy_conflicts_pending_when_not_explicitly_allowed(): void
    {
        $admin = User::factory()->admin()->create();
        $agent = User::factory()->communitySalesRepresentative()->create();

        Storage::disk('s3')->put('receipts/sales-records/pending-one.png', 'pending-legacy-content');
        Storage::disk('s3')->put('receipts/sales-records/pending-two.png', 'pending-legacy-content');

        foreach (['pending-one.png', 'pending-two.png'] as $file) {
            $record = SalesRecord::factory()->create(['agent_id' => $agent->id]);
            $record->updateQuietly(['receipt_path' => 'receipts/sales-records/'.$file]);
        }

        $reportPath = storage_path('app/test-document-audit-pending.csv');

        $this->artisan('documents:audit', [
            '--commit' => true,
            '--actor' => $admin->email,
            '--report' => $reportPath,
        ])->assertExitCode(0);

        $this->assertSame(2, DocumentFingerprint::query()->where('is_legacy', true)->count());
        $this->assertSame(0, DocumentFingerprint::query()->whereNotNull('legacy_approved_at')->count());
        $this->assertSame(2, DocumentFingerprint::query()->whereNull('duplicate_key')->count());

        File::delete($reportPath);
    }

    public function test_audit_command_does_not_write_when_run_as_a_dry_run(): void
    {
        $agent = User::factory()->communitySalesRepresentative()->create();

        Storage::disk('s3')->put('receipts/sales-records/dry-run.png', 'dry-run-content');

        $record = SalesRecord::factory()->create(['agent_id' => $agent->id]);
        $record->updateQuietly(['receipt_path' => 'receipts/sales-records/dry-run.png']);

        $reportPath = storage_path('app/test-document-audit-dry-run.csv');

        $this->artisan('documents:audit', [
            '--report' => $reportPath,
        ])->assertExitCode(0);

        $this->assertSame(0, DocumentFingerprint::query()->count());
        $this->assertNull(DocumentFingerprintService::enforcementStartedAt());
        $this->assertFileExists($reportPath);

        File::delete($reportPath);
    }
}
