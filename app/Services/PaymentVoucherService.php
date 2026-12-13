<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Models\CreditCollection;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\SalesRecord;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentVoucherService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): PaymentVoucher
    {
        $type = $data['type'] ?? VoucherType::Receipt->value;
        $type = $type instanceof VoucherType ? $type : VoucherType::tryFrom((string) $type);

        if (! $type) {
            throw ValidationException::withMessages([
                'type' => 'Select a valid voucher type.',
            ]);
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The voucher amount must be greater than zero.',
            ]);
        }

        $date = Carbon::parse($data['voucher_date'] ?? now());
        $whtRate = $type === VoucherType::Payment
            ? max(0, min(100, (float) ($data['wht_rate'] ?? 0)))
            : 0.0;
        $whtBase = $type === VoucherType::Payment
            ? max(0, round((float) ($data['wht_base'] ?? $amount), 2))
            : 0.0;
        $whtAmount = round(min($amount, $whtBase) * $whtRate / 100, 2);

        if ($whtAmount > $amount) {
            throw ValidationException::withMessages([
                'wht_rate' => 'Withholding tax cannot exceed the voucher amount.',
            ]);
        }

        return DB::transaction(function () use ($data, $actor, $type, $amount, $date, $whtRate, $whtBase, $whtAmount): PaymentVoucher {
            $bankAccountId = $data['bank_account_id'] ?? AccountingService::accountFor('bank')?->id;

            if (! $bankAccountId) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Select a bank or cash account.',
                ]);
            }

            $voucher = PaymentVoucher::create([
                'type' => $type,
                'number' => $data['number'] ?? DocumentNumberService::next(
                    $type === VoucherType::Receipt ? 'receipt_voucher' : 'payment_voucher',
                    $date,
                ),
                'voucher_date' => $date->toDateString(),
                'party_type' => $data['party_type'] ?? null,
                'party_id' => $data['party_id'] ?? null,
                'party_name' => $data['party_name'] ?? null,
                'amount' => $amount,
                'wht_rate' => $whtRate,
                'wht_base' => $whtBase > 0 ? $whtBase : null,
                'wht_amount' => $whtAmount,
                'payment_method' => $data['payment_method'] ?? 'bank_transfer',
                'reference' => $data['reference'] ?? null,
                'bank_account_id' => $bankAccountId,
                'status' => VoucherStatus::Draft,
                'credit_collection_id' => $data['credit_collection_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->id,
            ]);

            self::syncAllocations($voucher, $data['allocations'] ?? []);

            return $voucher->fresh(['allocations.invoice']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(PaymentVoucher $voucher, array $data, User $actor): PaymentVoucher
    {
        if (! $voucher->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft vouchers can be edited.',
            ]);
        }

        $type = $data['type'] ?? $voucher->type->value;
        $type = $type instanceof VoucherType ? $type : VoucherType::tryFrom((string) $type);

        if (! $type) {
            throw ValidationException::withMessages([
                'type' => 'Select a valid voucher type.',
            ]);
        }

        $amount = round((float) ($data['amount'] ?? 0), 2);

        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'The voucher amount must be greater than zero.',
            ]);
        }

        $date = Carbon::parse($data['voucher_date'] ?? $voucher->voucher_date);
        $whtRate = $type === VoucherType::Payment
            ? max(0, min(100, (float) ($data['wht_rate'] ?? 0)))
            : 0.0;
        $whtBase = $type === VoucherType::Payment
            ? max(0, round((float) ($data['wht_base'] ?? $amount), 2))
            : 0.0;
        $whtAmount = round(min($amount, $whtBase) * $whtRate / 100, 2);

        if ($whtAmount > $amount) {
            throw ValidationException::withMessages([
                'wht_rate' => 'Withholding tax cannot exceed the voucher amount.',
            ]);
        }

        return DB::transaction(function () use ($voucher, $data, $type, $amount, $date, $whtRate, $whtBase, $whtAmount): PaymentVoucher {
            $bankAccountId = $data['bank_account_id'] ?? $voucher->bank_account_id;

            if (! $bankAccountId) {
                throw ValidationException::withMessages([
                    'bank_account_id' => 'Select a bank or cash account.',
                ]);
            }

            $voucher->update([
                'type' => $type,
                'voucher_date' => $date->toDateString(),
                'party_type' => $data['party_type'] ?? $voucher->party_type,
                'party_id' => $data['party_id'] ?? $voucher->party_id,
                'party_name' => $data['party_name'] ?? $voucher->party_name,
                'amount' => $amount,
                'wht_rate' => $whtRate,
                'wht_base' => $whtBase > 0 ? $whtBase : null,
                'wht_amount' => $whtAmount,
                'payment_method' => $data['payment_method'] ?? $voucher->payment_method,
                'reference' => $data['reference'] ?? null,
                'bank_account_id' => $bankAccountId,
                'notes' => $data['notes'] ?? null,
            ]);

            self::syncAllocations($voucher, $data['allocations'] ?? []);

            return $voucher->fresh(['allocations.invoice']);
        });
    }

    public static function post(PaymentVoucher $voucher, User $actor): PaymentVoucher
    {
        $voucher->refresh()->load('allocations.invoice');

        if (! $voucher->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft vouchers can be posted.',
            ]);
        }

        $threshold = (float) config('finance.payment_voucher_approval_threshold', 0);

        if ($threshold > 0
            && (float) $voucher->amount > $threshold
            && ! $actor->isSeniorFinanceApprover()) {
            throw ValidationException::withMessages([
                'status' => 'This payment voucher exceeds the finance approval threshold and requires a General Accountant or Auditor.',
            ]);
        }

        $allocated = round((float) $voucher->allocations->sum('amount'), 2);

        if ($allocated > (float) $voucher->amount + 0.005) {
            throw ValidationException::withMessages([
                'allocations' => 'Allocations cannot exceed the voucher amount.',
            ]);
        }

        foreach ($voucher->allocations as $allocation) {
            if ($allocation->invoice && $allocation->amount > $allocation->invoice->outstandingBalance() + 0.005) {
                throw ValidationException::withMessages([
                    'allocations' => "The allocation exceeds the outstanding balance on invoice {$allocation->invoice->number}.",
                ]);
            }
        }

        DB::transaction(function () use ($voucher, $actor): void {
            AccountingPostingService::postVoucher($voucher, $actor);

            foreach ($voucher->allocations as $allocation) {
                if (! $allocation->invoice) {
                    continue;
                }

                $invoice = $allocation->invoice;
                $invoice->update([
                    'amount_paid' => round((float) $invoice->amount_paid + (float) $allocation->amount, 2),
                ]);
                $invoice->syncFinancialState();
            }
        });

        return $voucher->fresh(['allocations.invoice']);
    }

    public static function createFromCreditCollection(CreditCollection $collection, User $actor): PaymentVoucher
    {
        $existing = PaymentVoucher::query()
            ->where('credit_collection_id', $collection->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $sale = SalesRecord::query()->find($collection->sales_record_id);
        $invoice = $sale
            ? Invoice::query()->where('sales_record_id', $sale->id)->first()
            : null;

        $voucher = self::create([
            'type' => VoucherType::Receipt->value,
            'voucher_date' => $collection->collected_at?->toDateString() ?? now()->toDateString(),
            'party_type' => $sale?->customer ? $sale->customer::class : null,
            'party_id' => $sale?->customer_id,
            'party_name' => $sale?->customer?->customer_name ?? $sale?->customer_name,
            'amount' => (float) $collection->collected_amount,
            'payment_method' => 'bank_transfer',
            'reference' => 'Collection #'.$collection->id,
            'credit_collection_id' => $collection->id,
            'allocations' => $invoice && in_array($invoice->status, [InvoiceStatus::Posted, InvoiceStatus::PartiallyPaid], true) ? [[
                'invoice_id' => $invoice->id,
                'amount' => min((float) $collection->collected_amount, $invoice->outstandingBalance()),
            ]] : [],
        ], $actor);

        if (config('finance.auto_post', true)
            && AccountingService::configured()
            && AccountingService::periodIsOpenFor($collection->collected_at ?? now())) {
            self::post($voucher, $actor);
        }

        return $voucher->fresh();
    }

    /**
     * @param  array<int, array<string, mixed>>  $allocations
     */
    private static function syncAllocations(PaymentVoucher $voucher, array $allocations): void
    {
        $total = 0.0;

        foreach ($allocations as $allocation) {
            $amount = round((float) ($allocation['amount'] ?? 0), 2);

            if ($amount <= 0 || blank($allocation['invoice_id'] ?? null)) {
                continue;
            }

            $invoice = Invoice::query()->find($allocation['invoice_id']);

            if (! $invoice || ! in_array($invoice->status, [InvoiceStatus::Posted, InvoiceStatus::PartiallyPaid], true)) {
                throw ValidationException::withMessages([
                    'allocations' => 'Only open posted invoices can be allocated.',
                ]);
            }

            $total += $amount;

            $voucher->allocations()->create([
                'invoice_id' => $invoice->id,
                'amount' => $amount,
            ]);
        }

        if ($total > (float) $voucher->amount + 0.005) {
            throw ValidationException::withMessages([
                'allocations' => 'Allocations cannot exceed the voucher amount.',
            ]);
        }
    }
}
