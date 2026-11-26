<?php

namespace Tests\Feature\Finance;

use App\Enums\PayrollRunStatus;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use App\Services\AccountingService;
use App\Services\NigerianPayrollCalculator;
use App\Services\PayrollDocumentExporter;
use App\Services\PayrollService;
use Database\Seeders\FinanceChartOfAccountsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class PayrollProcessingTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FinanceChartOfAccountsSeeder::class);
        $this->actor = User::factory()->admin()->create();
    }

    public function test_the_nigerian_payroll_calculator_applies_paye_pension_and_nhf(): void
    {
        $employee = Employee::factory()->create([
            'basic_salary' => 300_000,
            'housing_allowance' => 100_000,
            'transport_allowance' => 50_000,
            'other_allowances' => 20_000,
            'pension_enabled' => true,
            'nhf_enabled' => true,
        ]);

        $result = NigerianPayrollCalculator::calculate($employee);

        $this->assertSame(470_000.0, $result['gross_salary']);
        $this->assertSame(36_000.0, $result['pension_employee']);
        $this->assertSame(45_000.0, $result['pension_employer']);
        $this->assertSame(58_466.67, $result['paye']);
        $this->assertSame(7_500.0, $result['nhf']);
        $this->assertSame(4_700.0, $result['nsitf']);
        $this->assertSame(4_700.0, $result['itf']);
        $this->assertSame(368_033.33, $result['net_pay']);
    }

    public function test_paye_bands_apply_progressively(): void
    {
        $this->assertSame(21_000.0, NigerianPayrollCalculator::payeOn(300_000));
        $this->assertSame(54_000.0, NigerianPayrollCalculator::payeOn(600_000));
        $this->assertSame(129_000.0, NigerianPayrollCalculator::payeOn(1_100_000));
    }

    public function test_payroll_can_be_created_calculated_approved_and_paid(): void
    {
        $employee = Employee::factory()->create([
            'basic_salary' => 300_000,
            'housing_allowance' => 100_000,
            'transport_allowance' => 50_000,
            'other_allowances' => 20_000,
        ]);

        Employee::factory()->inactive()->create();

        $run = PayrollService::create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'pay_date' => now()->endOfMonth()->toDateString(),
        ], $this->actor);

        $this->assertSame(PayrollRunStatus::Calculated, $run->status);
        $this->assertSame(1, $run->items()->count());
        $this->assertSame(470_000.0, (float) $run->gross_total);
        $this->assertSame(58_466.67, (float) $run->paye_total);
        $this->assertSame(36_000.0, (float) $run->pension_employee_total);
        $this->assertSame(45_000.0, (float) $run->pension_employer_total);
        $this->assertSame(7_500.0, (float) $run->nhf_total);
        $this->assertSame(368_033.33, (float) $run->net_total);
        $this->assertSame($employee->id, $run->items()->first()->employee_id);

        $run = PayrollService::approve($run, $this->actor);

        $this->assertSame(PayrollRunStatus::Approved, $run->status);
        $this->assertNotNull($run->journal_entry_id);
        $this->assertNotNull($run->approved_at);

        $entry = $run->journalEntry()->with('lines.account')->firstOrFail();
        $lines = $entry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(470_000.0, (float) $lines['6100']->debit);
        $this->assertSame(54_400.0, (float) $lines['6120']->debit);
        $this->assertSame(58_466.67, (float) $lines['2400']->credit);
        $this->assertSame(81_000.0, (float) $lines['2410']->credit);
        $this->assertSame(7_500.0, (float) $lines['2420']->credit);
        $this->assertSame(4_700.0, (float) $lines['2430']->credit);
        $this->assertSame(4_700.0, (float) $lines['2440']->credit);
        $this->assertSame(368_033.33, (float) $lines['2450']->credit);
        $this->assertTrue($entry->isBalanced());

        $bank = AccountingService::accountFor('bank');
        $run = PayrollService::pay($run, $this->actor, $bank->id);

        $this->assertSame(PayrollRunStatus::Paid, $run->status);
        $this->assertNotNull($run->payment_journal_entry_id);

        $paymentEntry = $run->paymentJournalEntry()->with('lines.account')->firstOrFail();
        $paymentLines = $paymentEntry->lines->keyBy(fn ($line): string => $line->account->code);

        $this->assertSame(368_033.33, (float) $paymentLines['2450']->debit);
        $this->assertSame(368_033.33, (float) $paymentLines['1010']->credit);
    }

    public function test_payslips_and_the_payroll_summary_export_as_pdf(): void
    {
        Employee::factory()->create();
        $run = PayrollService::create([], $this->actor);

        $payslip = PayrollDocumentExporter::payslip($run->items()->firstOrFail());
        $summary = PayrollDocumentExporter::payrollSummary($run);

        $this->assertInstanceOf(StreamedResponse::class, $payslip);
        $this->assertInstanceOf(StreamedResponse::class, $summary);
        $this->assertStringStartsWith('%PDF', $this->streamedContent($payslip));
        $this->assertStringStartsWith('%PDF', $this->streamedContent($summary));
    }

    private function streamedContent(StreamedResponse $response): string
    {
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        return is_string($content) ? $content : '';
    }

    public function test_a_draft_payroll_cannot_be_approved(): void
    {
        $run = PayrollRun::factory()->create([
            'status' => PayrollRunStatus::Draft,
            'created_by' => $this->actor->id,
        ]);

        $this->expectException(ValidationException::class);

        PayrollService::approve($run, $this->actor);
    }

    public function test_a_payroll_with_no_active_employees_cannot_be_calculated(): void
    {
        $run = PayrollRun::factory()->create([
            'status' => PayrollRunStatus::Draft,
            'created_by' => $this->actor->id,
        ]);

        $this->expectException(ValidationException::class);

        PayrollService::calculate($run, $this->actor);
    }

    public function test_approved_payroll_cannot_be_cancelled(): void
    {
        $employee = Employee::factory()->create();
        $run = PayrollService::create([], $this->actor);
        $run = PayrollService::approve($run, $this->actor);

        $this->expectException(ValidationException::class);

        PayrollService::cancel($run, $this->actor);
    }
}
