<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceDocumentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function createJournalEntry(array $data, User $actor): JournalEntry
    {
        return DB::transaction(function () use ($data, $actor): JournalEntry {
            $autoPost = $actor->isFinanceViewer();

            if ($autoPost) {
                FinanceSetupService::ensurePostingReadyFor(Carbon::parse($data['entry_date'] ?? now()));
            }

            $entry = AccountingService::createEntry(array_merge($data, ['post' => false]), $actor);

            return $autoPost
                ? AccountingService::post($entry, $actor)
                : $entry->fresh(['lines']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createInvoice(array $data, User $actor): Invoice
    {
        return DB::transaction(function () use ($data, $actor): Invoice {
            $autoPost = $actor->isFinanceViewer();

            if ($autoPost) {
                FinanceSetupService::ensurePostingReadyFor(Carbon::parse($data['invoice_date'] ?? now()));
            }

            $invoice = InvoiceService::create($data, $actor);

            return $autoPost
                ? InvoiceService::post($invoice, $actor)
                : $invoice->fresh(['lines']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createCreditNote(array $data, User $actor): CreditNote
    {
        return DB::transaction(function () use ($data, $actor): CreditNote {
            $autoPost = $actor->isFinanceViewer();

            if ($autoPost) {
                FinanceSetupService::ensurePostingReadyFor(Carbon::parse($data['credit_note_date'] ?? now()));
            }

            $creditNote = CreditNoteService::create($data, $actor);

            return $autoPost
                ? CreditNoteService::post($creditNote, $actor)
                : $creditNote->fresh(['lines']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createPaymentVoucher(array $data, User $actor): PaymentVoucher
    {
        return DB::transaction(function () use ($data, $actor): PaymentVoucher {
            $autoPost = $actor->isFinanceViewer();

            if ($autoPost) {
                FinanceSetupService::ensurePostingReadyFor(Carbon::parse($data['voucher_date'] ?? now()));
            }

            $voucher = PaymentVoucherService::create($data, $actor);

            return $autoPost
                ? PaymentVoucherService::post($voucher, $actor)
                : $voucher->fresh(['allocations.invoice']);
        });
    }

    public static function approve(
        JournalEntry|Invoice|CreditNote|PaymentVoucher $document,
        User $actor,
    ): JournalEntry|Invoice|CreditNote|PaymentVoucher {
        if (! $actor->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'Only finance users can post finance documents.',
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
