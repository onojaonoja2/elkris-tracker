<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\Account;
use App\Models\CreditNote;
use App\Models\GoodsReceiptNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\LandedCost;
use App\Models\PaymentVoucher;
use App\Models\PayrollRun;
use App\Models\ProductionRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountingPostingService
{
    public static function postInvoice(Invoice $invoice, User $actor): JournalEntry
    {
        if ($invoice->journal_entry_id) {
            throw ValidationException::withMessages([
                'status' => 'This invoice has already been posted.',
            ]);
        }

        if (! AccountingService::configured()) {
            throw ValidationException::withMessages([
                'status' => 'The chart of accounts is not configured. Seed the finance accounts first.',
            ]);
        }

        $invoice->loadMissing('lines');

        if ($invoice->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one line before posting this invoice.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $actor): JournalEntry {
            $lines = $invoice->type === InvoiceType::Sales
                ? self::salesInvoiceLines($invoice)
                : self::purchaseInvoiceLines($invoice);

            $entry = AccountingService::createEntry([
                'entry_date' => $invoice->invoice_date,
                'description' => "{$invoice->type->getLabel()} {$invoice->number}",
                'source_type' => Invoice::class,
                'source_id' => $invoice->id,
                'lines' => $lines,
            ], $actor);

            $invoice->update([
                'journal_entry_id' => $entry->id,
                'status' => InvoiceStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ]);

            $invoice->syncFinancialState();

            return $entry;
        });
    }

    public static function postGoodsReceipt(GoodsReceiptNote $receipt, User $actor): ?JournalEntry
    {
        if ($receipt->journal_entry_id) {
            return $receipt->journalEntry;
        }

        $inventory = AccountingService::accountFor('inventory');
        $grni = AccountingService::accountFor('goods_received_not_invoiced');

        if (! $inventory || ! $grni) {
            return null;
        }

        $receipt->loadMissing('items');

        $total = round((float) $receipt->items->sum(
            fn ($item): float => max(0, (float) $item->quantity_received - (float) $item->quantity_rejected) * (float) $item->unit_cost
        ), 2);

        if ($total <= 0) {
            return null;
        }

        return AccountingService::createEntry([
            'entry_date' => $receipt->received_date,
            'description' => "Goods receipt {$receipt->number}",
            'source_type' => GoodsReceiptNote::class,
            'source_id' => $receipt->id,
            'lines' => [
                [
                    'account_id' => $inventory->id,
                    'description' => 'Inventory received',
                    'debit' => $total,
                    'credit' => 0,
                ],
                [
                    'account_id' => $grni->id,
                    'description' => 'Goods received not invoiced',
                    'debit' => 0,
                    'credit' => $total,
                ],
            ],
        ], $actor);
    }

    public static function postPayroll(PayrollRun $run, User $actor): JournalEntry
    {
        $accounts = [
            'salaries' => AccountingService::accountFor('salaries_and_wages'),
            'employer' => AccountingService::accountFor('employer_statutory_expense'),
            'paye' => AccountingService::accountFor('paye_payable'),
            'pension' => AccountingService::accountFor('pension_payable'),
            'nhf' => AccountingService::accountFor('nhf_payable'),
            'nsitf' => AccountingService::accountFor('nsitf_payable'),
            'itf' => AccountingService::accountFor('itf_payable'),
            'net' => AccountingService::accountFor('net_pay_payable'),
            'other' => AccountingService::accountFor('other_payroll_deductions'),
        ];

        if (in_array(null, $accounts, true)) {
            throw ValidationException::withMessages([
                'status' => 'The payroll ledger accounts are not fully configured.',
            ]);
        }

        $gross = round((float) $run->gross_total, 2);
        $employerCost = round((float) $run->pension_employer_total + (float) $run->nsitf_total + (float) $run->itf_total, 2);

        $lines = [
            ['account_id' => $accounts['salaries']->id, 'description' => 'Gross salaries', 'debit' => $gross, 'credit' => 0],
        ];

        if ($employerCost > 0) {
            $lines[] = ['account_id' => $accounts['employer']->id, 'description' => 'Employer statutory contributions', 'debit' => $employerCost, 'credit' => 0];
        }

        $credits = [
            'paye' => (float) $run->paye_total,
            'pension' => (float) $run->pension_employee_total + (float) $run->pension_employer_total,
            'nhf' => (float) $run->nhf_total,
            'nsitf' => (float) $run->nsitf_total,
            'itf' => (float) $run->itf_total,
            'net' => (float) $run->net_total,
            'other' => (float) $run->other_deductions_total,
        ];

        foreach ($credits as $key => $amount) {
            if ($amount <= 0) {
                continue;
            }

            $lines[] = [
                'account_id' => $accounts[$key]->id,
                'description' => match ($key) {
                    'paye' => 'PAYE payable',
                    'pension' => 'Pension payable',
                    'nhf' => 'NHF payable',
                    'nsitf' => 'NSITF payable',
                    'itf' => 'ITF payable',
                    'other' => 'Other payroll deductions',
                    default => 'Net pay payable',
                },
                'debit' => 0,
                'credit' => round($amount, 2),
            ];
        }

        return AccountingService::createEntry([
            'entry_date' => $run->period_end,
            'description' => 'Payroll run '.$run->reference,
            'source_type' => PayrollRun::class,
            'source_id' => $run->id,
            'lines' => $lines,
        ], $actor);
    }

    public static function postPayrollPayment(PayrollRun $run, Account $bankAccount, User $actor): JournalEntry
    {
        $netPayable = AccountingService::accountFor('net_pay_payable');

        if (! $netPayable) {
            throw ValidationException::withMessages([
                'status' => 'The net pay payable account is not configured.',
            ]);
        }

        return AccountingService::createEntry([
            'entry_date' => $run->pay_date ?? now()->toDateString(),
            'description' => 'Payroll payment '.$run->reference,
            'source_type' => PayrollRun::class,
            'source_id' => $run->id,
            'lines' => [
                ['account_id' => $netPayable->id, 'description' => 'Net pay cleared', 'debit' => round((float) $run->net_total, 2), 'credit' => 0],
                ['account_id' => $bankAccount->id, 'description' => 'Payroll bank payment', 'debit' => 0, 'credit' => round((float) $run->net_total, 2)],
            ],
        ], $actor);
    }

    public static function postProductionWip(ProductionRun $run, User $actor): ?JournalEntry
    {
        $wip = AccountingService::accountFor('work_in_progress');
        $rawMaterials = AccountingService::accountFor('raw_materials_inventory');
        $accruals = AccountingService::accountFor('accruals');

        if (! $wip || ! $rawMaterials) {
            return null;
        }

        $material = round((float) $run->actual_material_cost, 2);
        $labour = round((float) $run->labor_cost, 2);
        $overhead = round((float) $run->overhead_cost, 2);
        $total = round($material + $labour + $overhead, 2);

        if ($total <= 0) {
            return null;
        }

        $lines = [
            [
                'account_id' => $wip->id,
                'description' => 'Production work in progress',
                'debit' => $total,
                'credit' => 0,
            ],
        ];

        if ($material > 0) {
            $lines[] = [
                'account_id' => $rawMaterials->id,
                'description' => 'Raw materials consumed',
                'debit' => 0,
                'credit' => $material,
            ];
        }

        if ($labour + $overhead > 0) {
            if (! $accruals) {
                return null;
            }

            $lines[] = [
                'account_id' => $accruals->id,
                'description' => 'Production labour and overhead accrued',
                'debit' => 0,
                'credit' => round($labour + $overhead, 2),
            ];
        }

        return AccountingService::createEntry([
            'entry_date' => $run->production_date,
            'description' => 'Production run '.($run->work_order_number ?? '#'.$run->id).' materials issued',
            'source_type' => ProductionRun::class,
            'source_id' => $run->id,
            'lines' => $lines,
        ], $actor);
    }

    public static function postProductionCompletion(ProductionRun $run, User $actor): ?JournalEntry
    {
        $inventory = AccountingService::accountFor('inventory');
        $wip = AccountingService::accountFor('work_in_progress');
        $total = round((float) $run->total_cost, 2);

        if (! $inventory || ! $wip || $total <= 0) {
            return null;
        }

        return AccountingService::createEntry([
            'entry_date' => $run->production_date,
            'description' => 'Production run '.($run->work_order_number ?? '#'.$run->id).' finished goods',
            'source_type' => ProductionRun::class,
            'source_id' => $run->id,
            'lines' => [
                [
                    'account_id' => $inventory->id,
                    'description' => 'Finished goods received',
                    'debit' => $total,
                    'credit' => 0,
                ],
                [
                    'account_id' => $wip->id,
                    'description' => 'Work in progress cleared',
                    'debit' => 0,
                    'credit' => $total,
                ],
            ],
        ], $actor);
    }

    public static function postLandedCost(LandedCost $landedCost, User $actor): ?JournalEntry
    {
        if ($landedCost->journal_entry_id) {
            return $landedCost->journalEntry;
        }

        $inventory = AccountingService::accountFor('inventory');
        $payable = AccountingService::accountFor('accounts_payable');

        if (! $inventory || ! $payable) {
            return null;
        }

        if ((float) $landedCost->amount <= 0) {
            return null;
        }

        return AccountingService::createEntry([
            'entry_date' => $landedCost->cost_date,
            'description' => "Landed cost {$landedCost->number} - {$landedCost->description}",
            'source_type' => LandedCost::class,
            'source_id' => $landedCost->id,
            'lines' => [
                [
                    'account_id' => $inventory->id,
                    'description' => 'Landed cost capitalised to inventory',
                    'debit' => round((float) $landedCost->amount, 2),
                    'credit' => 0,
                ],
                [
                    'account_id' => $payable->id,
                    'description' => 'Landed cost payable',
                    'debit' => 0,
                    'credit' => round((float) $landedCost->amount, 2),
                ],
            ],
        ], $actor);
    }

    public static function postCreditNote(CreditNote $creditNote, User $actor): JournalEntry
    {
        if ($creditNote->journal_entry_id) {
            throw ValidationException::withMessages([
                'status' => 'This credit note has already been posted.',
            ]);
        }

        if (! AccountingService::configured()) {
            throw ValidationException::withMessages([
                'status' => 'The chart of accounts is not configured. Seed the finance accounts first.',
            ]);
        }

        $creditNote->loadMissing('lines');

        if ($creditNote->lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one line before posting this credit note.',
            ]);
        }

        return DB::transaction(function () use ($creditNote, $actor): JournalEntry {
            $revenueAccount = AccountingService::accountFor('sales_revenue');
            $receivable = AccountingService::accountFor('accounts_receivable');

            if (! $revenueAccount || ! $receivable) {
                throw ValidationException::withMessages([
                    'status' => 'The sales revenue and receivable accounts are required.',
                ]);
            }

            $lines = [];
            $subtotal = 0.0;
            $taxTotal = 0.0;

            foreach ($creditNote->lines as $line) {
                $amount = round((float) $line->line_total, 2);
                $tax = round((float) $line->tax_amount, 2);
                $subtotal += $amount;
                $taxTotal += $tax;

                $lines[] = [
                    'account_id' => $line->account_id ?: $revenueAccount->id,
                    'description' => $line->description,
                    'debit' => $amount,
                    'credit' => 0,
                ];
            }

            if ($taxTotal > 0) {
                $vatPayable = AccountingService::accountFor('vat_payable');

                if (! $vatPayable) {
                    throw ValidationException::withMessages([
                        'status' => 'A VAT payable account is required for taxed credit notes.',
                    ]);
                }

                $lines[] = [
                    'account_id' => $vatPayable->id,
                    'description' => 'VAT on credit note',
                    'debit' => round($taxTotal, 2),
                    'credit' => 0,
                ];
            }

            $lines[] = [
                'account_id' => $receivable->id,
                'description' => 'Credit note receivable',
                'debit' => 0,
                'credit' => round($subtotal + $taxTotal, 2),
                'party_type' => $creditNote->customer ? $creditNote->customer::class : null,
                'party_id' => $creditNote->customer_id,
            ];

            $entry = AccountingService::createEntry([
                'entry_date' => $creditNote->credit_note_date,
                'description' => "Credit Note {$creditNote->number}",
                'source_type' => CreditNote::class,
                'source_id' => $creditNote->id,
                'lines' => $lines,
            ], $actor);

            $creditNote->update([
                'journal_entry_id' => $entry->id,
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ]);

            if ($creditNote->invoice) {
                $invoice = $creditNote->invoice;
                $invoice->update([
                    'amount_credited' => round((float) $invoice->amount_credited + (float) $creditNote->total, 2),
                ]);
                $invoice->syncFinancialState();
            }

            return $entry;
        });
    }

    public static function postVoucher(PaymentVoucher $voucher, User $actor): JournalEntry
    {
        if ($voucher->journal_entry_id) {
            throw ValidationException::withMessages([
                'status' => 'This voucher has already been posted.',
            ]);
        }

        if (! AccountingService::configured()) {
            throw ValidationException::withMessages([
                'status' => 'The chart of accounts is not configured. Seed the finance accounts first.',
            ]);
        }

        return DB::transaction(function () use ($voucher, $actor): JournalEntry {
            $bank = $voucher->bankAccount ?: AccountingService::accountFor('bank');
            $receivable = AccountingService::accountFor('accounts_receivable');
            $payable = AccountingService::accountFor('accounts_payable');

            if (! $bank) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Select a bank or cash account for this voucher.',
                ]);
            }

            if ($voucher->type === VoucherType::Receipt) {
                if (! $receivable) {
                    throw ValidationException::withMessages([
                        'status' => 'An accounts receivable account is required for receipts.',
                    ]);
                }

                $lines = [
                    [
                        'account_id' => $bank->id,
                        'description' => $voucher->party_name ?? 'Receipt',
                        'debit' => round((float) $voucher->amount, 2),
                        'credit' => 0,
                    ],
                    [
                        'account_id' => $receivable->id,
                        'description' => $voucher->party_name ?? 'Receipt',
                        'debit' => 0,
                        'credit' => round((float) $voucher->amount, 2),
                        'party_type' => $voucher->party_type,
                        'party_id' => $voucher->party_id,
                    ],
                ];
            } else {
                if (! $payable) {
                    throw ValidationException::withMessages([
                        'status' => 'An accounts payable account is required for payments.',
                    ]);
                }

                $amount = round((float) $voucher->amount, 2);
                $whtAmount = round(min($amount, (float) $voucher->wht_amount), 2);
                $cashPaid = round($amount - $whtAmount, 2);

                $lines = [
                    [
                        'account_id' => $payable->id,
                        'description' => $voucher->party_name ?? 'Payment',
                        'debit' => $amount,
                        'credit' => 0,
                        'party_type' => $voucher->party_type,
                        'party_id' => $voucher->party_id,
                    ],
                    [
                        'account_id' => $bank->id,
                        'description' => $voucher->party_name ?? 'Payment',
                        'debit' => 0,
                        'credit' => $cashPaid,
                    ],
                ];

                if ($whtAmount > 0) {
                    $whtPayable = AccountingService::accountFor('wht_payable');

                    if (! $whtPayable) {
                        throw ValidationException::withMessages([
                            'status' => 'A withholding tax payable account is required for WHT payments.',
                        ]);
                    }

                    $lines[] = [
                        'account_id' => $whtPayable->id,
                        'description' => 'Withholding tax withheld',
                        'debit' => 0,
                        'credit' => $whtAmount,
                    ];
                }
            }

            $entry = AccountingService::createEntry([
                'entry_date' => $voucher->voucher_date,
                'description' => "{$voucher->type->getLabel()} {$voucher->number}",
                'source_type' => PaymentVoucher::class,
                'source_id' => $voucher->id,
                'lines' => $lines,
            ], $actor);

            $voucher->update([
                'journal_entry_id' => $entry->id,
                'status' => VoucherStatus::Posted,
                'posted_at' => now(),
                'posted_by' => $actor->id,
            ]);

            return $entry;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function salesInvoiceLines(Invoice $invoice): array
    {
        $receivable = AccountingService::accountFor('accounts_receivable');
        $revenue = AccountingService::accountFor('sales_revenue');

        if (! $receivable || ! $revenue) {
            throw ValidationException::withMessages([
                'status' => 'The receivable and sales revenue accounts are required.',
            ]);
        }

        $lines = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;

        foreach ($invoice->lines as $line) {
            $amount = round((float) $line->line_total, 2);
            $tax = round((float) $line->tax_amount, 2);
            $subtotal += $amount;
            $taxTotal += $tax;

            $lines[] = [
                'account_id' => $line->account_id ?: $revenue->id,
                'description' => $line->description,
                'debit' => 0,
                'credit' => $amount,
            ];
        }

        if ($taxTotal > 0) {
            $vatPayable = AccountingService::accountFor('vat_payable');

            if (! $vatPayable) {
                throw ValidationException::withMessages([
                    'status' => 'A VAT payable account is required for taxed invoices.',
                ]);
            }

            $lines[] = [
                'account_id' => $vatPayable->id,
                'description' => 'VAT on sales',
                'debit' => 0,
                'credit' => round($taxTotal, 2),
            ];
        }

        $lines[] = [
            'account_id' => $receivable->id,
            'description' => 'Accounts receivable',
            'debit' => round($subtotal + $taxTotal, 2),
            'credit' => 0,
            'party_type' => $invoice->customer ? $invoice->customer::class : null,
            'party_id' => $invoice->customer_id,
        ];

        return $lines;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function purchaseInvoiceLines(Invoice $invoice): array
    {
        $payable = AccountingService::accountFor('accounts_payable');
        $purchases = AccountingService::accountFor('purchases') ?: AccountingService::accountFor('operating_expenses');
        $grni = AccountingService::accountFor('goods_received_not_invoiced');
        $useGrni = $invoice->purchase_order_id !== null || $invoice->goods_receipt_note_id !== null;

        if (! $payable || ! $purchases || ($useGrni && ! $grni)) {
            throw ValidationException::withMessages([
                'status' => 'The payable, purchase/expense and GRN accrual accounts are required.',
            ]);
        }

        $lines = [];
        $subtotal = 0.0;
        $taxTotal = 0.0;

        foreach ($invoice->lines as $line) {
            $amount = round((float) $line->line_total, 2);
            $tax = round((float) $line->tax_amount, 2);
            $subtotal += $amount;
            $taxTotal += $tax;

            $lines[] = [
                'account_id' => $useGrni ? $grni->id : ($line->account_id ?: $purchases->id),
                'description' => $line->description,
                'debit' => $amount,
                'credit' => 0,
            ];
        }

        if ($taxTotal > 0) {
            $vatReceivable = AccountingService::accountFor('vat_receivable');

            if (! $vatReceivable) {
                throw ValidationException::withMessages([
                    'status' => 'A VAT receivable account is required for taxed purchase invoices.',
                ]);
            }

            $lines[] = [
                'account_id' => $vatReceivable->id,
                'description' => 'VAT on purchases',
                'debit' => round($taxTotal, 2),
                'credit' => 0,
            ];
        }

        $lines[] = [
            'account_id' => $payable->id,
            'description' => 'Accounts payable',
            'debit' => 0,
            'credit' => round($subtotal + $taxTotal, 2),
            'party_type' => $invoice->supplier ? $invoice->supplier::class : null,
            'party_id' => $invoice->supplier_id,
        ];

        return $lines;
    }
}
