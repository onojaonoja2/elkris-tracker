<?php

namespace Tests\Feature\Finance;

use App\Enums\PayrollRunStatus;
use App\Enums\StatutoryRemittanceType;
use App\Enums\UserRole;
use App\Filament\Pages\HrDashboard;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\PayrollService;
use App\Services\TaxStatutoryService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class HrPayrollAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
    }

    public function test_hr_can_access_the_payroll_workspace(): void
    {
        $hr = User::factory()->hr()->create();

        $this->actingAs($hr);

        foreach ([
            '/admin/hr-dashboard',
            '/admin/employees',
            '/admin/employees/create',
            '/admin/payroll-runs',
            '/admin/payroll-runs/create',
        ] as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/admin')->assertRedirect('/admin/hr-dashboard');
    }

    public function test_hr_cannot_access_finance_or_statutory_screens(): void
    {
        $this->actingAs(User::factory()->hr()->create());

        foreach ([
            '/admin/financial-reports',
            '/admin/invoices',
            '/admin/tax-statutory',
            '/admin/fixed-assets',
            '/admin/depreciation-schedule',
            '/admin/executive-dashboard',
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_hr_can_create_and_calculate_payroll_but_cannot_approve_or_pay(): void
    {
        Employee::factory()->create();
        $hr = User::factory()->hr()->create();
        $admin = User::factory()->admin()->create();

        $run = PayrollService::create([], $hr);

        $this->assertSame(PayrollRunStatus::Calculated, $run->status);
        $this->assertTrue($hr->isPayrollViewer());
        $this->assertFalse($hr->isPayrollApprover());

        PayrollService::calculate($run, $hr);

        try {
            PayrollService::approve($run, $hr);
            $this->fail('HR should not be able to approve payroll.');
        } catch (ValidationException) {
            $this->assertSame(PayrollRunStatus::Calculated, $run->fresh()->status);
        }

        $run = PayrollService::approve($run, $admin);

        try {
            PayrollService::pay($run, $hr, AccountingService::accountFor('bank')->id);
            $this->fail('HR should not be able to pay payroll.');
        } catch (ValidationException) {
            $this->assertSame(PayrollRunStatus::Approved, $run->fresh()->status);
        }

        $run = PayrollService::pay($run, $admin, AccountingService::accountFor('bank')->id);

        $this->assertSame(PayrollRunStatus::Paid, $run->status);
    }

    public function test_hr_cannot_record_statutory_remittances(): void
    {
        $hr = User::factory()->hr()->create();

        $this->expectException(ValidationException::class);

        TaxStatutoryService::remit(
            StatutoryRemittanceType::Paye,
            1,
            now(),
            AccountingService::accountFor('bank'),
            $hr,
            now()->startOfMonth(),
            now()->endOfMonth(),
        );
    }

    public function test_hr_can_cancel_a_draft_payroll_run(): void
    {
        $hr = User::factory()->hr()->create();
        $run = PayrollRun::factory()->create([
            'status' => PayrollRunStatus::Draft,
            'created_by' => $hr->id,
        ]);

        PayrollService::cancel($run, $hr);

        $this->assertSame(PayrollRunStatus::Cancelled, $run->fresh()->status);
    }

    public function test_approve_and_pay_actions_are_hidden_from_hr(): void
    {
        Employee::factory()->create();
        $hr = User::factory()->hr()->create();
        $run = PayrollService::create([], $hr);

        $this->actingAs($hr);

        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])
            ->assertOk()
            ->assertActionVisible('calculate')
            ->assertActionHidden('approve')
            ->assertActionHidden('pay');

        Livewire::test(ListPayrollRuns::class)
            ->assertOk()
            ->assertTableActionVisible('calculate', $run)
            ->assertTableActionHidden('approve', $run)
            ->assertTableActionHidden('pay', $run);

        $admin = User::factory()->admin()->create();
        $run = PayrollService::approve($run, $admin);

        $this->actingAs($admin);

        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])
            ->assertOk()
            ->assertActionVisible('pay');

        $this->actingAs($hr);

        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])
            ->assertOk()
            ->assertActionHidden('pay');
    }

    public function test_hr_can_download_the_payroll_summary(): void
    {
        Employee::factory()->create();
        $hr = User::factory()->hr()->create();
        $run = PayrollService::create([], $hr);

        $this->actingAs($hr);

        Livewire::test(ViewPayrollRun::class, ['record' => $run->id])
            ->callAction('pdf')
            ->assertFileDownloaded('payroll-'.$run->reference.'.pdf', null, 'application/pdf');
    }

    public function test_the_hr_dashboard_loads(): void
    {
        Employee::factory()->create();
        $hr = User::factory()->hr()->create();
        PayrollService::create([], $hr);

        $this->actingAs($hr);

        Livewire::test(HrDashboard::class)
            ->assertOk();
    }

    public function test_admin_and_general_manager_can_assign_the_hr_role(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->assertSame('HR', UserForm::getRoleOptions()['hr']);

        $this->actingAs(User::factory()->generalManager()->create());
        $this->assertSame('HR', UserForm::getRoleOptions()['hr']);

        $this->assertTrue(User::factory()->hr()->create()->isHr());
        $this->assertContains(UserRole::Hr->value, UserRole::payrollViewers());
        $this->assertNotContains(UserRole::Hr->value, UserRole::payrollApprovers());
    }
}
