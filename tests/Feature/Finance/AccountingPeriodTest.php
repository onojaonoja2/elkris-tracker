<?php

namespace Tests\Feature\Finance;

use App\Enums\AccountingPeriodStatus;
use App\Filament\Resources\AccountingPeriods\Pages\CreateAccountingPeriod;
use App\Filament\Resources\AccountingPeriods\Pages\EditAccountingPeriod;
use App\Models\AccountingPeriod;
use App\Models\User;
use App\Services\AccountingPeriodService;
use App\Services\AccountingService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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

    public function test_duplicate_accounting_period_ranges_are_rejected_with_a_validation_error(): void
    {
        $existing = AccountingPeriod::create([
            'name' => 'Existing Period',
            'start_date' => '2027-01-01',
            'end_date' => '2027-01-31',
            'status' => AccountingPeriodStatus::Open,
        ]);

        $this->actingAs(User::factory()->auditor()->create());

        Livewire::test(CreateAccountingPeriod::class)
            ->fillForm([
                'name' => 'Duplicate Period',
                'start_date' => '2027-01-01',
                'end_date' => '2027-01-31',
            ])
            ->call('create')
            ->assertHasFormErrors(['start_date']);

        $this->assertSame(1, AccountingPeriod::query()->whereDate('start_date', '2027-01-01')->count());

        Livewire::test(EditAccountingPeriod::class, ['record' => $existing->id])
            ->fillForm([
                'name' => 'Existing Period Updated',
                'start_date' => '2027-01-01',
                'end_date' => '2027-01-31',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Existing Period Updated', $existing->fresh()->name);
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
