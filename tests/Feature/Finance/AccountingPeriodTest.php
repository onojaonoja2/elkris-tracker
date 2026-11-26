<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountingPeriodStatus;
use App\Models\AccountingPeriod;
use App\Models\User;
use App\Services\AccountingPeriodService;
use App\Services\AccountingService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountingPeriodTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_period_can_be_closed_and_reopened(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);
        $actor = User::factory()->admin()->create();
        $period = AccountingPeriod::query()->forDate(now())->firstOrFail();

        AccountingPeriodService::close($period, $actor);
        $period->refresh();

        $this->assertSame(AccountingPeriodStatus::Closed, $period->status);
        $this->assertSame($actor->id, $period->closed_by);

        AccountingPeriodService::reopen($period, $actor);
        $period->refresh();

        $this->assertSame(AccountingPeriodStatus::Open, $period->status);
        $this->assertNull($period->closed_by);
    }

    public function test_the_seeded_chart_of_accounts_is_complete(): void
    {
        $this->seed(FinanceChartOfAccountsSeeder::class);

        $this->assertTrue(AccountingService::configured());
        $this->assertDatabaseHas('accounts', ['code' => '1100', 'type' => 'asset']);
        $this->assertDatabaseHas('accounts', ['code' => '4000', 'type' => 'income']);
        $this->assertDatabaseHas('accounts', ['code' => '2000', 'type' => 'liability']);
    }
}
