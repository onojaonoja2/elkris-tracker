<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceDocumentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function createJournalEntry(array $data, User $actor): JournalEntry
    {
        return AccountingService::createEntry(array_merge($data, [
            'post' => $actor->canApproveFinanceDocuments(),
        ]), $actor);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createInvoice(array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($data, $actor): Invoice {
            $invoice = InvoiceService::create($data, $actor);

            if ($actor->canApproveFinanceDocuments()) {
                $invoice = InvoiceService::post($invoice, $actor);
            }

            return $invoice;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createCreditNote(array $data, User $actor): CreditNote
    {
        return DB::transaction(function () use ($data, $actor): CreditNote {
            $creditNote = CreditNoteService::create($data, $actor);

            if ($actor->canApproveFinanceDocuments()) {
                $creditNote = CreditNoteService::post($creditNote, $actor);
            }

            return $creditNote;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createPaymentVoucher(array $data, User $actor): PaymentVoucher
    {
        return DB::transaction(function () use ($data, $actor): PaymentVoucher {
            $voucher = PaymentVoucherService::create($data, $actor);

            if ($actor->canApproveFinanceDocuments()) {
                $voucher = PaymentVoucherService::post($voucher, $actor);
            }

            return $voucher;
        });
    }

    public static function approve(
        JournalEntry|Invoice|CreditNote|PaymentVoucher $document,
        User $actor,
    ): JournalEntry|Invoice|CreditNote|PaymentVoucher {
        if (! $actor->canApproveFinanceDocuments()) {
            throw ValidationException::withMessages([
                'status' => 'Only a General Accountant, Auditor or Admin may approve finance documents.',
            ]);
        }

        return match (true) {
            $document instanceof JournalEntry => AccountingService::post($document, $actor),
            $document instanceof Invoice => InvoiceService::post($document, $actor),
            $document instanceof CreditNote => CreditNoteService::post($document, $actor),
            $document instanceof PaymentVoucher => PaymentVoucherService::post($document, $actor),
        };
    }
}
