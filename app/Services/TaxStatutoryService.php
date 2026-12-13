<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\PayrollRunStatus;
use App\Enums\StatutoryRemittanceType;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\PayrollRun;
use App\Models\StatutoryRemittance;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TaxStatutoryService
{
    /**
     * @return array<string, mixed>
     */
    public static function vatSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $sales = self::invoicesForPeriod('sales', $from, $to);
        $purchases = self::invoicesForPeriod('purchase', $from, $to);

        $outputVat = round((float) $sales->sum('tax_total'), 2);
        $inputVat = round((float) $purchases->sum('tax_total'), 2);

        return [
            'output_vat' => $outputVat,
            'input_vat' => $inputVat,
            'net_vat' => round($outputVat - $inputVat, 2),
            'sales' => $sales,
            'purchases' => $purchases,
            'sales_taxable' => round((float) $sales->sum('subtotal'), 2),
            'purchases_taxable' => round((float) $purchases->sum('subtotal'), 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function whtSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $purchaseInvoices = Invoice::query()
            ->purchase()
            ->whereIn('status', self::postedStatuses())
            ->whereDate('invoice_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('invoice_date', '<=', Carbon::parse($to)->toDateString())
            ->where('wht_amount', '>', 0)
            ->with('supplier')
            ->orderBy('invoice_date')
            ->get();

        $vouchers = PaymentVoucher::query()
            ->where('type', VoucherType::Payment->value)
            ->where('status', VoucherStatus::Posted->value)
            ->whereDate('voucher_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('voucher_date', '<=', Carbon::parse($to)->toDateString())
            ->where('wht_amount', '>', 0)
            ->orderBy('voucher_date')
            ->get();

        $remittances = StatutoryRemittance::query()
            ->where('type', StatutoryRemittanceType::Wht->value)
            ->whereDate('remittance_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('remittance_date', '<=', Carbon::parse($to)->toDateString())
            ->with('bankAccount')
            ->orderBy('remittance_date')
            ->get();

        return [
            'expected_wht' => round((float) $purchaseInvoices->sum('wht_amount'), 2),
            'withheld_wht' => round((float) $vouchers->sum('wht_amount'), 2),
            'remitted_wht' => round((float) $remittances->sum('amount'), 2),
            'outstanding_wht' => self::liabilityOutstanding(StatutoryRemittanceType::Wht),
            'purchase_invoices' => $purchaseInvoices,
            'vouchers' => $vouchers,
            'remittances' => $remittances,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function payrollSummary(CarbonInterface $from, CarbonInterface $to): array
    {
        $runs = PayrollRun::query()
            ->whereIn('status', [PayrollRunStatus::Approved->value, PayrollRunStatus::Paid->value])
            ->whereDate('period_end', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('period_end', '<=', Carbon::parse($to)->toDateString())
            ->withCount('items')
            ->orderBy('period_end')
            ->get();

        return [
            'gross' => round((float) $runs->sum('gross_total'), 2),
            'paye' => round((float) $runs->sum('paye_total'), 2),
            'pension_employee' => round((float) $runs->sum('pension_employee_total'), 2),
            'pension_employer' => round((float) $runs->sum('pension_employer_total'), 2),
            'nhf' => round((float) $runs->sum('nhf_total'), 2),
            'nsitf' => round((float) $runs->sum('nsitf_total'), 2),
            'itf' => round((float) $runs->sum('itf_total'), 2),
            'net_pay' => round((float) $runs->sum('net_total'), 2),
            'runs' => $runs,
            'outstanding' => self::outstandingStatutoryBalances(),
        ];
    }

    /**
     * @return array<string, float>
     */
    public static function outstandingStatutoryBalances(): array
    {
        $balances = [];

        foreach ([
            StatutoryRemittanceType::Paye,
            StatutoryRemittanceType::Pension,
            StatutoryRemittanceType::Nhf,
            StatutoryRemittanceType::Nsitf,
            StatutoryRemittanceType::Itf,
            StatutoryRemittanceType::Wht,
        ] as $type) {
            $balances[$type->value] = self::liabilityOutstanding($type);
        }

        return $balances;
    }

    public static function liabilityOutstanding(StatutoryRemittanceType $type): float
    {
        $account = AccountingService::accountFor($type->accountKey());

        if (! $account) {
            return 0.0;
        }

        return round(max(0, -AccountingService::accountBalance($account, Carbon::parse('9999-12-31'))), 2);
    }

    public static function remit(
        StatutoryRemittanceType $type,
        float $amount,
        CarbonInterface|string $remittanceDate,
        Account $bankAccount,
        User $actor,
        CarbonInterface|string $periodStart,
        CarbonInterface|string $periodEnd,
        ?string $reference = null,
        ?string $notes = null,
    ): StatutoryRemittance {
        if (! $actor->canAccessFinance()) {
            throw ValidationException::withMessages([
                'type' => 'Only finance users can record statutory remittances.',
            ]);
        }

        if (in_array($type, [StatutoryRemittanceType::NetPay, StatutoryRemittanceType::Other], true)) {
            throw ValidationException::withMessages([
                'type' => 'Select a statutory liability to remit.',
            ]);
        }

        $amount = round($amount, 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The remittance amount must be greater than zero.',
            ]);
        }

        if (! $bankAccount->is_cash) {
            throw ValidationException::withMessages([
                'bank_account_id' => 'Select a valid bank or cash account.',
            ]);
        }

        $liability = AccountingService::accountFor($type->accountKey());

        if (! $liability) {
            throw ValidationException::withMessages([
                'type' => 'The statutory payable account is not configured.',
            ]);
        }

        $outstanding = self::liabilityOutstanding($type);

        if ($amount > $outstanding + 0.005) {
            throw ValidationException::withMessages([
                'amount' => 'The remittance exceeds the outstanding '.$type->getLabel().' liability of ₦'.number_format($outstanding, 2).'.',
            ]);
        }

        return DB::transaction(function () use ($type, $amount, $remittanceDate, $bankAccount, $actor, $periodStart, $periodEnd, $reference, $notes, $liability): StatutoryRemittance {
            $remittance = StatutoryRemittance::create([
                'type' => $type,
                'period_start' => Carbon::parse($periodStart)->toDateString(),
                'period_end' => Carbon::parse($periodEnd)->toDateString(),
                'amount' => $amount,
                'remittance_date' => Carbon::parse($remittanceDate)->toDateString(),
                'bank_account_id' => $bankAccount->id,
                'reference' => $reference,
                'notes' => $notes,
                'created_by' => $actor->id,
            ]);

            $entry = AccountingService::createEntry([
                'entry_date' => Carbon::parse($remittanceDate),
                'description' => $type->getLabel().' remittance',
                'source_type' => StatutoryRemittance::class,
                'source_id' => $remittance->id,
                'lines' => [
                    ['account_id' => $liability->id, 'description' => $type->getLabel().' remitted', 'debit' => $amount, 'credit' => 0],
                    ['account_id' => $bankAccount->id, 'description' => $type->getLabel().' remittance', 'debit' => 0, 'credit' => $amount],
                ],
            ], $actor);

            $remittance->update(['journal_entry_id' => $entry->id]);

            return $remittance->fresh(['bankAccount', 'journalEntry']);
        });
    }

    /**
     * @return Collection<int, StatutoryRemittance>
     */
    public static function remittances(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return StatutoryRemittance::query()
            ->whereDate('remittance_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('remittance_date', '<=', Carbon::parse($to)->toDateString())
            ->with(['bankAccount', 'creator'])
            ->orderByDesc('remittance_date')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * @return Collection<int, Invoice>
     */
    private static function invoicesForPeriod(string $type, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return Invoice::query()
            ->where('type', $type)
            ->whereIn('status', self::postedStatuses())
            ->whereDate('invoice_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('invoice_date', '<=', Carbon::parse($to)->toDateString())
            ->with(['customer', 'supplier'])
            ->orderBy('invoice_date')
            ->get();
    }

    /**
     * @return array<int, string>
     */
    private static function postedStatuses(): array
    {
        return [
            InvoiceStatus::Posted->value,
            InvoiceStatus::PartiallyPaid->value,
            InvoiceStatus::Paid->value,
        ];
    }
}
