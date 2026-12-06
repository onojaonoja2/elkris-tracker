<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountingPeriodStatus;
use App\Enums\JournalEntryStatus;
use App\Models\AccountingPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\AccountingService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccountingCoreTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
    }

    public function test_a_balanced_journal_entry_posts_to_the_trial_balance(): void
    {
        $entry = $this->postSimpleEntry(1250);

        $this->assertSame(JournalEntryStatus::Posted, $entry->status);
        $this->assertTrue($entry->isBalanced());
        $this->assertSame('JV-'.now()->year.'-000001', $entry->reference);

        $trial = AccountingService::trialBalance(now()->startOfYear(), now());

        $receivable = $trial->firstWhere(fn (array $row): bool => $row['account']->code === '1100');
        $revenue = $trial->firstWhere(fn (array $row): bool => $row['account']->code === '4000');

        $this->assertSame(1250.0, $receivable['debit']);
        $this->assertSame(1250.0, $revenue['credit']);
    }

    public function test_unbalanced_journal_entries_are_rejected(): void
    {
        $receivable = AccountingService::accountFor('accounts_receivable');
        $revenue = AccountingService::accountFor('sales_revenue');

        $this->expectException(ValidationException::class);

        AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Unbalanced',
            'lines' => [
                ['account_id' => $receivable->id, 'debit' => 1000],
                ['account_id' => $revenue->id, 'credit' => 900],
            ],
        ], $this->actor);
    }

    public function test_a_journal_line_cannot_be_both_a_debit_and_credit(): void
    {
        $receivable = AccountingService::accountFor('accounts_receivable');
        $revenue = AccountingService::accountFor('sales_revenue');

        $this->expectException(ValidationException::class);

        AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Invalid line',
            'lines' => [
                ['account_id' => $receivable->id, 'debit' => 100, 'credit' => 100],
                ['account_id' => $revenue->id, 'credit' => 200],
            ],
        ], $this->actor);
    }

    public function test_posted_entries_are_immutable_and_can_be_reversed(): void
    {
        $entry = $this->postSimpleEntry(500);

        $this->expectException(ValidationException::class);

        $entry->update(['description' => 'Changed']);
    }

    public function test_a_reversal_creates_an_opposite_entry_and_marks_the_original_reversed(): void
    {
        $entry = $this->postSimpleEntry(500);

        $reversal = AccountingService::reverse($entry, $this->actor, 'Duplicate posting');

        $this->assertSame(JournalEntryStatus::Reversed, $entry->fresh()->status);
        $this->assertSame($entry->id, $reversal->reversal_of_id);
        $this->assertTrue($reversal->isBalanced());

        $trial = AccountingService::trialBalance(now()->startOfYear(), now());
        $receivable = $trial->firstWhere(fn (array $row): bool => $row['account']->code === '1100');

        $this->assertSame(0.0, $receivable['balance']);
    }

    public function test_a_closed_period_blocks_new_postings(): void
    {
        $period = AccountingPeriod::query()->forDate(now())->firstOrFail();
        $period->update(['status' => AccountingPeriodStatus::Closed]);

        $this->expectException(ValidationException::class);

        $this->postSimpleEntry(100);
    }

    public function test_general_ledger_calculates_a_running_balance(): void
    {
        $this->postSimpleEntry(300);
        $this->postSimpleEntry(200);

        $account = AccountingService::accountFor('accounts_receivable');
        $ledger = AccountingService::generalLedger($account, now()->startOfYear(), now());

        $this->assertSame(0.0, $ledger['opening_balance']);
        $this->assertSame(500.0, $ledger['closing_balance']);
        $this->assertSame(300.0, $ledger['lines'][0]['balance']);
        $this->assertSame(500.0, $ledger['lines'][1]['balance']);
    }

    public function test_profit_and_loss_and_balance_sheet_reflect_the_postings(): void
    {
        $this->postSimpleEntry(1000);
        $expense = AccountingService::accountFor('operating_expenses');
        $bank = AccountingService::accountFor('bank');

        AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Expense',
            'lines' => [
                ['account_id' => $expense->id, 'debit' => 250],
                ['account_id' => $bank->id, 'credit' => 250],
            ],
        ], $this->actor);

        $profit = AccountingService::profitAndLoss(now()->startOfYear(), now());
        $balanceSheet = AccountingService::balanceSheet(now());

        $this->assertSame(1000.0, $profit['total_income']);
        $this->assertSame(250.0, $profit['total_expenses']);
        $this->assertSame(750.0, $profit['net_profit']);
        $this->assertSame(750.0, $balanceSheet['assets']->sum('amount'));
        $this->assertSame(750.0, $balanceSheet['total_equity']);
        $this->assertSame(
            $balanceSheet['total_assets'],
            $balanceSheet['total_liabilities_and_equity'],
        );
    }

    public function test_cash_flow_reconciles_the_cash_movement(): void
    {
        $this->postSimpleEntry(1000);

        $cash = AccountingService::accountFor('bank');
        $revenue = AccountingService::accountFor('sales_revenue');

        AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Cash sale',
            'lines' => [
                ['account_id' => $cash->id, 'debit' => 1000],
                ['account_id' => $revenue->id, 'credit' => 1000],
            ],
        ], $this->actor);

        $cashFlow = AccountingService::cashFlow(now()->startOfYear(), now());

        $this->assertSame(0.0, $cashFlow['opening_cash']);
        $this->assertSame(1000.0, $cashFlow['closing_cash']);
        $this->assertSame(1000.0, $cashFlow['net_change']);
        $this->assertSame(2000.0, $cashFlow['net_profit']);
    }

    private function postSimpleEntry(float $amount): JournalEntry
    {
        $receivable = AccountingService::accountFor('accounts_receivable');
        $revenue = AccountingService::accountFor('sales_revenue');

        return AccountingService::createEntry([
            'entry_date' => now()->toDateString(),
            'description' => 'Credit sale',
            'lines' => [
                ['account_id' => $receivable->id, 'debit' => $amount],
                ['account_id' => $revenue->id, 'credit' => $amount],
            ],
        ], $this->actor);
    }
}
