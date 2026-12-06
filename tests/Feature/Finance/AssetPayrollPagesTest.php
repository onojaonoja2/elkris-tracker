<?php

namespace Tests\Feature\Finance;

use App\Filament\Pages\DepreciationSchedule;
use App\Filament\Pages\TaxStatutory;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\FixedAssets\Pages\CreateFixedAsset;
use App\Filament\Resources\PayrollRuns\Pages\CreatePayrollRun;
use App\Models\Employee;
use App\Models\FixedAsset;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\PayrollService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AssetPayrollPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_finance_users_can_open_asset_payroll_and_statutory_screens(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        foreach ([
            '/admin/fixed-assets',
            '/admin/fixed-assets/create',
            '/admin/payroll-runs',
            '/admin/payroll-runs/create',
            '/admin/employees',
            '/admin/employees/create',
            '/admin/depreciation-schedule',
            '/admin/tax-statutory',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_non_finance_users_cannot_open_asset_payroll_and_statutory_screens(): void
    {
        $this->actingAs(User::factory()->sales()->create());

        $this->get('/admin/fixed-assets')->assertForbidden();
        $this->get('/admin/payroll-runs')->assertForbidden();
        $this->get('/admin/employees')->assertForbidden();
        $this->get('/admin/depreciation-schedule')->assertForbidden();
        $this->get('/admin/tax-statutory')->assertForbidden();
    }

    public function test_asset_and_payroll_detail_pages_load(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        $asset = FixedAsset::factory()->create();
        $this->get('/admin/fixed-assets/'.$asset->id)->assertOk();

        Employee::factory()->create();
        $run = PayrollService::create([], auth()->user());
        $this->get('/admin/payroll-runs/'.$run->id)->assertOk();
    }

    public function test_a_fixed_asset_can_be_created_through_the_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateFixedAsset::class)
            ->fillForm([
                'code' => 'FA-TEST-001',
                'name' => 'Delivery Van',
                'category' => 'Motor Vehicle',
                'acquisition_date' => now()->toDateString(),
                'cost' => 2_500_000,
                'residual_value' => 250_000,
                'useful_life_months' => 60,
                'depreciation_method' => 'straight_line',
                'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('fixed_assets', [
            'code' => 'FA-TEST-001',
            'name' => 'Delivery Van',
            'cost' => 2_500_000,
        ]);
    }

    public function test_an_employee_can_be_created_through_the_form(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'employee_number' => 'EMP-TEST-001',
                'first_name' => 'Ada',
                'last_name' => 'Okafor',
                'email' => 'ada@example.com',
                'status' => 'active',
                'basic_salary' => 300_000,
                'housing_allowance' => 100_000,
                'transport_allowance' => 50_000,
                'other_allowances' => 20_000,
                'pension_enabled' => true,
                'nhf_enabled' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('employees', [
            'employee_number' => 'EMP-TEST-001',
            'first_name' => 'Ada',
            'last_name' => 'Okafor',
        ]);
    }

    public function test_payroll_can_be_started_from_the_form(): void
    {
        Employee::factory()->create();
        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(CreatePayrollRun::class)
            ->fillForm([
                'period_start' => now()->startOfMonth()->toDateString(),
                'period_end' => now()->endOfMonth()->toDateString(),
                'pay_date' => now()->endOfMonth()->toDateString(),
            ])
            ->call('create')
            ->assertHasNoFormErrors()
            ->assertRedirect();

        $run = PayrollRun::query()->firstOrFail();

        $this->assertSame(1, $run->items()->count());
        $this->assertSame('calculated', $run->status->value);
    }

    public function test_the_statutory_page_can_switch_tabs(): void
    {
        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(TaxStatutory::class)
            ->assertOk()
            ->call('setTab', 'wht')
            ->assertSet('tab', 'wht')
            ->call('setTab', 'payroll')
            ->assertSet('tab', 'payroll')
            ->call('setTab', 'vat')
            ->assertSet('tab', 'vat');
    }

    public function test_the_depreciation_schedule_page_loads(): void
    {
        FixedAsset::factory()->create();
        $this->actingAs(User::factory()->accountant()->create());

        Livewire::test(DepreciationSchedule::class)
            ->assertOk();
    }
}
