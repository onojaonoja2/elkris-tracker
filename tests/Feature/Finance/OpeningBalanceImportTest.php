<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use App\Services\AccountingService;
use App\Services\OpeningBalanceImportService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class OpeningBalanceImportTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    /** @var array<int, string> */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (File::exists($file)) {
                File::delete($file);
            }
        }

        parent::tearDown();
    }

    public function test_balanced_opening_balances_are_posted_to_the_ledger(): void
    {
        $path = $this->csvFile([
            ['account_code', 'debit', 'credit', 'description'],
            ['1000', '500000', '0', 'Opening cash'],
            ['3000', '0', '500000', 'Opening share capital'],
        ]);

        $result = OpeningBalanceImportService::import($path, now(), $this->actor);

        $this->assertSame(2, $result['lines']);
        $this->assertSame(500_000.0, $result['debit']);
        $this->assertSame(500_000.0, $result['credit']);
        $this->assertStringStartsWith('OB-', $result['entry']->reference);
        $this->assertTrue($result['entry']->isBalanced());

        $cash = AccountingService::accountFor('cash');
        $capital = AccountingService::accountFor('share_capital');

        $this->assertSame(500_000.0, AccountingService::accountBalance($cash, now()));
        $this->assertSame(-500_000.0, AccountingService::accountBalance($capital, now()));
    }

    public function test_unbalanced_opening_balances_are_rejected(): void
    {
        $path = $this->csvFile([
            ['account_code', 'debit', 'credit'],
            ['1000', '500000', '0'],
            ['3000', '0', '450000'],
        ]);

        $this->expectException(ValidationException::class);

        OpeningBalanceImportService::import($path, now(), $this->actor);
    }

    public function test_unknown_account_codes_are_rejected(): void
    {
        $path = $this->csvFile([
            ['account_code', 'debit', 'credit'],
            ['9999', '500', '0'],
            ['3000', '0', '500'],
        ]);

        $this->expectException(ValidationException::class);

        OpeningBalanceImportService::import($path, now(), $this->actor);
    }

    public function test_a_second_import_requires_force(): void
    {
        $path = $this->csvFile([
            ['account_code', 'debit', 'credit'],
            ['1000', '100', '0'],
            ['3000', '0', '100'],
        ]);

        OpeningBalanceImportService::import($path, now(), $this->actor);

        try {
            OpeningBalanceImportService::import($path, now(), $this->actor);
            $this->fail('Expected a validation exception for a duplicate opening balance import.');
        } catch (ValidationException) {
            $this->assertDatabaseCount('journal_entries', 1);
        }

        OpeningBalanceImportService::import($path, now(), $this->actor, true);

        $this->assertDatabaseCount('journal_entries', 2);
    }

    public function test_the_command_imports_opening_balances(): void
    {
        $path = $this->csvFile([
            ['account_code', 'debit', 'credit'],
            ['1000', '250000', '0'],
            ['3000', '0', '250000'],
        ]);

        $this->artisan('finance:import-opening-balances', [
            'file' => $path,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertDatabaseHas('journal_entries', [
            'description' => 'Opening balances',
            'status' => 'posted',
        ]);
    }

    public function test_a_template_of_balance_sheet_accounts_can_be_written(): void
    {
        $path = $this->csvFile([]);

        OpeningBalanceImportService::writeTemplate($path);

        $contents = File::get($path);

        $this->assertStringContainsString('account_code', $contents);
        $this->assertStringContainsString('1500', $contents);
        $this->assertStringContainsString('3000', $contents);
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function csvFile(array $rows): string
    {
        $path = tempnam(sys_get_temp_dir(), 'opening_balances_');
        $this->assertIsString($path);
        $this->temporaryFiles[] = $path;

        $handle = fopen($path, 'w');

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        fclose($handle);

        return $path;
    }
}
