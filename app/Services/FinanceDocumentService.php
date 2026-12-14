<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class FinanceDocumentService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function createJournalEntry(array $data, User $actor): JournalEntry
    {
        $entry = AccountingService::createEntry(array_merge($data, ['post' => false]), $actor);

        if ($actor->canApproveFinanceDocuments()) {
            try {
                $entry = AccountingService::post($entry, $actor);
            } catch (ValidationException $exception) {
                self::notifyPostingFailure('Journal entry', $exception);
            }
        }

        return $entry->fresh(['lines']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createInvoice(array $data, User $actor): Invoice
    {
        $invoice = InvoiceService::create($data, $actor);

        if ($actor->canApproveFinanceDocuments()) {
            try {
                $invoice = InvoiceService::post($invoice, $actor);
            } catch (ValidationException $exception) {
                self::notifyPostingFailure('Invoice', $exception);
            }
        }

        return $invoice->fresh(['lines', 'journalEntry']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createCreditNote(array $data, User $actor): CreditNote
    {
        $creditNote = CreditNoteService::create($data, $actor);

        if ($actor->canApproveFinanceDocuments()) {
            try {
                $creditNote = CreditNoteService::post($creditNote, $actor);
            } catch (ValidationException $exception) {
                self::notifyPostingFailure('Credit note', $exception);
            }
        }

        return $creditNote->fresh(['lines', 'journalEntry']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createPaymentVoucher(array $data, User $actor): PaymentVoucher
    {
        $voucher = PaymentVoucherService::create($data, $actor);

        if ($actor->canApproveFinanceDocuments()) {
            try {
                $voucher = PaymentVoucherService::post($voucher, $actor);
            } catch (ValidationException $exception) {
                self::notifyPostingFailure('Payment voucher', $exception);
            }
        }

        return $voucher->fresh(['allocations.invoice', 'journalEntry']);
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

    private static function notifyPostingFailure(string $documentLabel, ValidationException $exception): void
    {
        $reason = collect($exception->errors())->flatten()->filter()->implode(' ');

        Notification::make()
            ->warning()
            ->title($documentLabel.' saved as draft')
            ->body('It could not be posted automatically: '.($reason !== '' ? $reason : $exception->getMessage()))
            ->send();
    }
}
