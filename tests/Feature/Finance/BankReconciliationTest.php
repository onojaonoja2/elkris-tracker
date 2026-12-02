<?php

namespace Tests\Feature\Finance;

use App\Enums\BankStatementLineStatus;
use App\Filament\Resources\BankStatementLines\Pages\ListBankStatementLines;
use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\BankReconciliationService;
use App\Support\BankStatementCsvTemplate;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
        $this->bank = AccountingService::accountFor('bank');
    }

    public function test_statement_lines_can_be_matched_to_bank_journal_lines(): void
    {
        $journalLine = $this->postBankReceipt(1000);

        $statementLine = BankStatementLine::create([
            'bank_account_id' => $this->bank->id,
            'statement_date' => now()->toDateString(),
            'description' => 'Customer payment',
            'reference' => 'TRF-001',
            'type' => 'credit',
            'amount' => 1000,
            'status' => BankStatementLineStatus::Unmatched,
            'imported_by' => $this->actor->id,
        ]);

        $summary = BankReconciliationService::summary($this->bank, now()->startOfYear(), now());

        $this->assertSame(1000.0, $summary['book_balance']);
        $this->assertSame(1000.0, $summary['unmatched_net']);
        $this->assertSame(1, $summary['unmatched_count']);
        $this->assertTrue(BankReconciliationService::candidateJournalLines($statementLine)->contains($journalLine));

        BankReconciliationService::match($statementLine, $journalLine, $this->actor);

        $statementLine->refresh();
        $summary = BankReconciliationService::summary($this->bank, now()->startOfYear(), now());

        $this->assertSame(BankStatementLineStatus::Matched, $statementLine->status);
        $this->assertSame($journalLine->id, $statementLine->matched_journal_line_id);
        $this->assertSame(0, $summary['unmatched_count']);
        $this->assertSame(1000.0, $summary['reconciled_balance']);
    }

    public function test_a_statement_line_cannot_match_a_wrong_amount(): void
    {
        $journalLine = $this->postBankReceipt(1000);

        $statementLine = BankStatementLine::create([
            'bank_account_id' => $this->bank->id,
            'statement_date' => now()->toDateString(),
            'description' => 'Customer payment',
            'type' => 'credit',
            'amount' => 900,
            'status' => BankStatementLineStatus::Unmatched,
        ]);

        $this->expectException(ValidationException::class);

        BankReconciliationService::match($statementLine, $journalLine, $this->actor);
    }

    public function test_matching_can_be_undone(): void
    {
        $journalLine = $this->postBankReceipt(1000);

        $statementLine = BankStatementLine::create([
            'bank_account_id' => $this->bank->id,
            'statement_date' => now()->toDateString(),
            'description' => 'Customer payment',
            'type' => 'credit',
            'amount' => 1000,
            'status' => BankStatementLineStatus::Unmatched,
        ]);

        BankReconciliationService::match($statementLine, $journalLine, $this->actor);
        BankReconciliationService::unmatch($statementLine->fresh());

        $this->assertSame(BankStatementLineStatus::Unmatched, $statementLine->fresh()->status);
        $this->assertNull($statementLine->fresh()->matched_journal_line_id);
    }

    public function test_a_csv_bank_statement_can_be_imported(): void
    {
        $csv = "date,description,reference,type,amount\n"
            .now()->toDateString().",Customer transfer,TRF-1,credit,1500\n"
            .now()->toDateString().",Bank charges,CHG-1,debit,25\n";

        $result = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);

        $this->assertSame(2, $result->imported);
        $this->assertSame(0, $result->duplicates);
        $this->assertSame([], $result->errors);
        $this->assertDatabaseHas('bank_statement_lines', [
            'bank_account_id' => $this->bank->id,
            'type' => 'credit',
            'amount' => 1500,
        ]);
        $this->assertDatabaseHas('bank_statement_lines', [
            'bank_account_id' => $this->bank->id,
            'type' => 'debit',
            'amount' => 25,
        ]);
    }

    public function test_a_debit_credit_bank_statement_csv_can_be_imported(): void
    {
        $csv = "date,description,reference,debit,credit\n"
            .now()->toDateString().",Customer transfer,TRF-2,,2000\n"
            .now()->toDateString().",Bank charges,CHG-2,30,\n";

        $result = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);

        $this->assertSame(2, $result->imported);
        $this->assertDatabaseHas('bank_statement_lines', [
            'type' => 'credit',
            'amount' => 2000,
            'reference' => 'TRF-2',
        ]);
        $this->assertDatabaseHas('bank_statement_lines', [
            'type' => 'debit',
            'amount' => 30,
            'reference' => 'CHG-2',
        ]);
    }

    public function test_csv_headers_and_amounts_are_normalised(): void
    {
        $csv = "Transaction Date,Narration,Ref,Withdrawal,Deposit\n"
            .now()->format('d/m/Y').",Transfer,TRF-3,,\"₦1,500.00\"\n";

        $result = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);

        $this->assertSame(1, $result->imported);
        $this->assertDatabaseHas('bank_statement_lines', [
            'type' => 'credit',
            'amount' => 1500,
            'reference' => 'TRF-3',
        ]);
    }

    public function test_invalid_csv_rows_block_the_whole_import(): void
    {
        $csv = "date,description,reference,type,amount\n"
            ."not-a-date,Bad row,BAD-1,credit,100\n"
            .now()->toDateString().",Good row,OK-1,credit,200\n";

        $result = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);

        $this->assertTrue($result->hasErrors());
        $this->assertSame(0, $result->imported);
        $this->assertDatabaseCount('bank_statement_lines', 0);
    }

    public function test_duplicate_csv_rows_are_skipped_and_reported(): void
    {
        $csv = "date,description,reference,type,amount\n"
            .now()->toDateString().",Customer transfer,TRF-4,credit,1500\n"
            .now()->toDateString().",Bank charges,CHG-4,debit,25\n";

        $first = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);
        $second = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);

        $this->assertSame(2, $first->imported);
        $this->assertSame(0, $second->imported);
        $this->assertSame(2, $second->duplicates);
        $this->assertDatabaseCount('bank_statement_lines', 2);
    }

    public function test_repeated_headers_and_summary_rows_are_skipped(): void
    {
        $csv = "date,description,reference,type,amount\n"
            .now()->toDateString().",Customer transfer,TRF-5,credit,1500\n"
            ."date,description,reference,type,amount\n"
            ."Closing balance,,,,5000\n"
            .now()->toDateString().",Bank charges,CHG-5,debit,25\n";

        $result = BankReconciliationService::importCsv($this->bank, $csv, $this->actor);

        $this->assertSame(2, $result->imported);
        $this->assertSame([], $result->errors);
    }

    public function test_the_sample_csv_template_uses_the_debit_and_credit_columns(): void
    {
        $contents = BankStatementCsvTemplate::contents();

        $this->assertStringStartsWith('date,description,reference,debit,credit', $contents);
        $this->assertStringContainsString('Customer transfer', $contents);
    }

    public function test_the_sample_csv_can_be_downloaded(): void
    {
        $this->actingAs($this->actor);

        Livewire::test(ListBankStatementLines::class)
            ->callTableAction('downloadSampleCsv')
            ->assertFileDownloaded('bank-statement-sample.csv');
    }

    private function postBankReceipt(float $amount): JournalLine
    {
        $revenue = AccountingService::accountFor('sales_revenue');

        $entry = AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Bank receipt',
            'lines' => [
                ['account_id' => $this->bank->id, 'debit' => $amount],
                ['account_id' => $revenue->id, 'credit' => $amount],
            ],
        ], $this->actor);

        return $entry->lines()->where('account_id', $this->bank->id)->firstOrFail();
    }
}
