<?php

namespace App\Services;

use App\Enums\PayrollRunStatus;
use App\Models\Account;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): PayrollRun
    {
        self::assertPayrollViewer($actor);

        $periodStart = Carbon::parse($data['period_start'] ?? now()->startOfMonth());
        $periodEnd = Carbon::parse($data['period_end'] ?? now()->endOfMonth());

        if ($periodStart->greaterThan($periodEnd)) {
            throw ValidationException::withMessages([
                'period_end' => 'The payroll period end must be after the start.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $periodStart, $periodEnd): PayrollRun {
            $run = PayrollRun::create([
                'reference' => $data['reference'] ?? DocumentNumberService::next('payroll_run', $periodEnd),
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'pay_date' => isset($data['pay_date']) ? Carbon::parse($data['pay_date'])->toDateString() : null,
                'status' => PayrollRunStatus::Draft,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            self::calculate($run, $actor);

            return $run->fresh(['items']);
        });
    }

    public static function calculate(PayrollRun $run, ?User $actor = null): PayrollRun
    {
        if ($actor) {
            self::assertPayrollViewer($actor);
        }

        $run->refresh();

        if (! $run->isDraft() && ! $run->isCalculated()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft or calculated payroll runs can be recalculated.',
            ]);
        }

        return DB::transaction(function () use ($run): PayrollRun {
            $run->items()->delete();
            $totals = [
                'gross_total' => 0.0,
                'paye_total' => 0.0,
                'pension_employee_total' => 0.0,
                'pension_employer_total' => 0.0,
                'nhf_total' => 0.0,
                'nsitf_total' => 0.0,
                'itf_total' => 0.0,
                'other_deductions_total' => 0.0,
                'net_total' => 0.0,
            ];
            $calculationKeys = [
                'gross_total' => 'gross_salary',
                'paye_total' => 'paye',
                'pension_employee_total' => 'pension_employee',
                'pension_employer_total' => 'pension_employer',
                'nhf_total' => 'nhf',
                'nsitf_total' => 'nsitf',
                'itf_total' => 'itf',
                'other_deductions_total' => 'other_deductions',
                'net_total' => 'net_pay',
            ];

            Employee::query()->active()->orderBy('employee_number')->each(function (Employee $employee) use ($run, &$totals, $calculationKeys): void {
                $calculation = NigerianPayrollCalculator::calculate($employee);

                $run->items()->create([
                    'employee_id' => $employee->id,
                    'employee_number' => $employee->employee_number,
                    'employee_name' => $employee->fullName(),
                    'department' => $employee->department,
                    ...$calculation,
                ]);

                foreach ($calculationKeys as $totalKey => $calculationKey) {
                    $totals[$totalKey] = round($totals[$totalKey] + (float) $calculation[$calculationKey], 2);
                }
            });

            if ($run->items()->count() === 0) {
                throw ValidationException::withMessages([
                    'status' => 'There are no active employees to include in this payroll run.',
                ]);
            }

            $run->update([...$totals, 'status' => PayrollRunStatus::Calculated]);

            return $run->fresh('items');
        });
    }

    public static function approve(PayrollRun $run, User $actor): PayrollRun
    {
        self::assertPayrollApprover($actor);
        $run->refresh()->load('items');

        $threshold = (float) config('finance.payroll_approval_threshold', 0);

        if ($threshold > 0
            && (float) $run->gross_total > $threshold
            && ! $actor->isSeniorFinanceApprover()) {
            throw ValidationException::withMessages([
                'status' => 'This payroll run exceeds the finance approval threshold and requires a General Accountant or Auditor.',
            ]);
        }

        if (! $run->isCalculated()) {
            throw ValidationException::withMessages([
                'status' => 'Only calculated payroll runs can be approved.',
            ]);
        }

        if (! AccountingService::configured()) {
            throw ValidationException::withMessages([
                'status' => 'The chart of accounts is not configured for payroll posting.',
            ]);
        }

        return DB::transaction(function () use ($run, $actor): PayrollRun {
            $entry = AccountingPostingService::postPayroll($run, $actor);

            $run->update([
                'status' => PayrollRunStatus::Approved,
                'journal_entry_id' => $entry->id,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);

            return $run->fresh(['items', 'journalEntry']);
        });
    }

    public static function pay(PayrollRun $run, User $actor, int $bankAccountId): PayrollRun
    {
        self::assertPayrollApprover($actor);
        $run->refresh();

        $threshold = (float) config('finance.payroll_approval_threshold', 0);

        if ($threshold > 0
            && (float) $run->gross_total > $threshold
            && ! $actor->isSeniorFinanceApprover()) {
            throw ValidationException::withMessages([
                'status' => 'This payroll run exceeds the finance approval threshold and requires a General Accountant or Auditor.',
            ]);
        }

        if (! $run->isApproved()) {
            throw ValidationException::withMessages([
                'status' => 'Only approved payroll runs can be paid.',
            ]);
        }

        $bank = Account::query()->where('is_cash', true)->find($bankAccountId);

        if (! $bank) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Select a valid bank or cash account.',
            ]);
        }

        return DB::transaction(function () use ($run, $actor, $bank): PayrollRun {
            $entry = AccountingPostingService::postPayrollPayment($run, $bank, $actor);

            $run->update([
                'status' => PayrollRunStatus::Paid,
                'payment_journal_entry_id' => $entry->id,
                'pay_date' => $run->pay_date?->toDateString() ?? now()->toDateString(),
                'paid_by' => $actor->id,
                'paid_at' => now(),
            ]);

            return $run->fresh(['items', 'journalEntry', 'paymentJournalEntry']);
        });
    }

    public static function cancel(PayrollRun $run, User $actor): void
    {
        self::assertPayrollViewer($actor);

        if ($run->isPaid() || $run->isApproved()) {
            throw ValidationException::withMessages([
                'status' => 'Approved or paid payroll runs cannot be cancelled.',
            ]);
        }

        $run->update(['status' => PayrollRunStatus::Cancelled]);
    }

    private static function assertPayrollViewer(User $actor): void
    {
        if (! $actor->isPayrollViewer()) {
            throw ValidationException::withMessages([
                'status' => 'You are not authorised to prepare payroll.',
            ]);
        }
    }

    private static function assertPayrollApprover(User $actor): void
    {
        if (! $actor->isPayrollApprover()) {
            throw ValidationException::withMessages([
                'status' => 'Only a finance approver can approve or pay payroll.',
            ]);
        }
    }
}
