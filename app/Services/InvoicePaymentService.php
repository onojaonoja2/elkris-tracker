<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VoucherType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InvoicePaymentService
{
    public const PAYMENT_METHODS = [
        'bank_transfer' => 'Bank Transfer',
        'cash' => 'Cash',
        'cheque' => 'Cheque',
        'pos' => 'POS',
        'mobile_money' => 'Mobile Money',
    ];

    public static function canRedeem(Invoice $invoice, ?User $actor = null): bool
    {
        $actor ??= auth()->user();

        if (! $actor instanceof User || ! $actor->canManageStaffOrderFulfilment()) {
            return false;
        }

        return $invoice->type === InvoiceType::Sales
            && in_array($invoice->status, [InvoiceStatus::Posted, InvoiceStatus::PartiallyPaid], true)
            && $invoice->outstandingBalance() > 0.005;
    }

    /**
     * Record and post a full or partial receipt against a sales invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public static function redeem(Invoice $invoice, User $actor, array $data): PaymentVoucher
    {
        if (! $actor->canManageStaffOrderFulfilment()) {
            throw ValidationException::withMessages([
                'payment_status' => 'You are not authorised to redeem invoice payments.',
            ]);
        }

        $paymentStatus = $data['payment_status'] ?? null;

        if (! in_array($paymentStatus, ['full', 'partial'], true)) {
            throw ValidationException::withMessages([
                'payment_status' => 'Select full or partial payment.',
            ]);
        }

        $paymentMethod = (string) ($data['payment_method'] ?? 'bank_transfer');

        if (! array_key_exists($paymentMethod, self::PAYMENT_METHODS)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Select a valid payment method.',
            ]);
        }

        $paymentDate = Carbon::parse($data['payment_date'] ?? now());
        $reference = filled($data['reference'] ?? null)
            ? trim((string) $data['reference'])
            : null;

        return DB::transaction(function () use ($invoice, $actor, $data, $paymentStatus, $paymentMethod, $paymentDate, $reference): PaymentVoucher {
            $lockedInvoice = Invoice::query()
                ->whereKey($invoice->getKey())
                ->lockForUpdate()
                ->first();

            if (! $lockedInvoice) {
                throw ValidationException::withMessages([
                    'payment_status' => 'The invoice could not be found.',
                ]);
            }

            if ($lockedInvoice->type !== InvoiceType::Sales) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Only sales invoices can be redeemed from this flow.',
                ]);
            }

            if ($lockedInvoice->status === InvoiceStatus::Draft) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Post the invoice before recording a payment.',
                ]);
            }

            if ($lockedInvoice->status === InvoiceStatus::Void) {
                throw ValidationException::withMessages([
                    'payment_status' => 'Void invoices cannot be redeemed.',
                ]);
            }

            if (! in_array($lockedInvoice->status, [InvoiceStatus::Posted, InvoiceStatus::PartiallyPaid], true)) {
                throw ValidationException::withMessages([
                    'payment_status' => 'This invoice has no outstanding balance.',
                ]);
            }

            $outstanding = round($lockedInvoice->outstandingBalance(), 2);

            if ($outstanding <= 0.005) {
                throw ValidationException::withMessages([
                    'payment_status' => 'This invoice has no outstanding balance.',
                ]);
            }

            $amount = $paymentStatus === 'full'
                ? $outstanding
                : round((float) ($data['amount_paid'] ?? 0), 2);

            if ($paymentStatus === 'partial') {
                if ($amount <= 0) {
                    throw ValidationException::withMessages([
                        'amount_paid' => 'Enter the amount paid.',
                    ]);
                }

                if ($amount >= $outstanding - 0.005) {
                    throw ValidationException::withMessages([
                        'amount_paid' => 'Partial payment must be less than the outstanding balance of ₦'
                            .number_format($outstanding, 2).'. Select Full Payment to settle the balance.',
                    ]);
                }
            }

            FinanceSetupService::ensurePostingReadyFor($paymentDate);

            $lockedInvoice->loadMissing('customer');

            $voucher = PaymentVoucherService::create([
                'type' => VoucherType::Receipt->value,
                'voucher_date' => $paymentDate->toDateString(),
                'party_type' => Customer::class,
                'party_id' => $lockedInvoice->customer_id,
                'party_name' => $lockedInvoice->customer?->customer_name,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'reference' => $reference,
                'notes' => 'Payment for Invoice '.$lockedInvoice->number,
                'allocations' => [[
                    'invoice_id' => $lockedInvoice->id,
                    'amount' => $amount,
                ]],
            ], $actor);

            PaymentVoucherService::post($voucher, $actor);

            return $voucher->fresh(['allocations.invoice']);
        });
    }
}
