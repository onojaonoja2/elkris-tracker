<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\JournalEntryStatus;
use App\Enums\VoucherStatus;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\PaymentVoucher;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class FinanceDocumentReviewService
{
    public static function flag(
        Invoice|PaymentVoucher|JournalEntry $document,
        User $actor,
        string $reason,
    ): Invoice|PaymentVoucher|JournalEntry {
        if (! $actor->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'Only finance users can flag documents.',
            ]);
        }

        $label = self::label($document);

        if (($document instanceof Invoice && $document->status === InvoiceStatus::Void)
            || ($document instanceof PaymentVoucher && $document->status === VoucherStatus::Cancelled)
            || ($document instanceof JournalEntry && $document->status === JournalEntryStatus::Reversed)) {
            throw ValidationException::withMessages([
                'status' => "{$label} cannot be flagged.",
            ]);
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'flag_reason' => 'A flag reason is required.',
            ]);
        }

        $document->update([
            'flagged_by' => $actor->id,
            'flagged_at' => now(),
            'flag_reason' => $reason,
            'flag_resolved_by' => null,
            'flag_resolved_at' => null,
            'flag_resolution_notes' => null,
        ]);

        NotificationService::notifyRoles(
            ['admin', 'general_accountant', 'auditor', 'accountant', 'manager', 'general_manager'],
            'finance_document_flagged',
            $label.' flagged for review',
            self::description($document).' was flagged: '.$reason,
            $document->id,
            self::resourceType($document),
        );

        return $document->fresh();
    }

    public static function resolveFlag(
        Invoice|PaymentVoucher|JournalEntry $document,
        User $actor,
        ?string $notes = null,
    ): Invoice|PaymentVoucher|JournalEntry {
        if (! $actor->isFinanceViewer()) {
            throw ValidationException::withMessages([
                'status' => 'Only finance users can resolve document flags.',
            ]);
        }

        if (! $document->isFlagged()) {
            throw ValidationException::withMessages([
                'status' => 'This document has no active flag to resolve.',
            ]);
        }

        $document->update([
            'flag_resolved_by' => $actor->id,
            'flag_resolved_at' => now(),
            'flag_resolution_notes' => filled($notes) ? trim((string) $notes) : null,
        ]);

        if ($document->flagged_by && (int) $document->flagged_by !== (int) $actor->id) {
            NotificationService::notifyUser(
                (int) $document->flagged_by,
                'finance_document_flag_resolved',
                'Document flag resolved',
                'The flag on '.self::label($document).' has been resolved.',
                $document->id,
                self::resourceType($document),
            );
        }

        return $document->fresh();
    }

    private static function label(Invoice|PaymentVoucher|JournalEntry $document): string
    {
        return match (true) {
            $document instanceof Invoice => 'Invoice '.$document->number,
            $document instanceof PaymentVoucher => 'Voucher '.$document->number,
            default => 'Journal entry '.($document->reference ?? '#'.$document->id),
        };
    }

    private static function description(Invoice|PaymentVoucher|JournalEntry $document): string
    {
        return match (true) {
            $document instanceof Invoice => $document->number.' ('.($document->customer?->customer_name ?? 'Customer').')',
            $document instanceof PaymentVoucher => $document->number.' ('.($document->party_name ?? 'Party').')',
            default => ($document->reference ?? 'Journal #'.$document->id).' — '.$document->description,
        };
    }

    private static function resourceType(Invoice|PaymentVoucher|JournalEntry $document): string
    {
        return match (true) {
            $document instanceof Invoice => 'invoice',
            $document instanceof PaymentVoucher => 'payment_voucher',
            default => 'journal_entry',
        };
    }
}
