<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreditNoteService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function create(array $data, User $actor): CreditNote
    {
        $lines = self::prepareLines($data['lines'] ?? []);

        self::assertHeader($data);

        $date = Carbon::parse($data['credit_note_date'] ?? now());

        return DB::transaction(function () use ($data, $actor, $lines, $date): CreditNote {
            $creditNote = CreditNote::create([
                'number' => $data['number'] ?? DocumentNumberService::next('credit_note', $date),
                'customer_id' => $data['customer_id'],
                'invoice_id' => $data['invoice_id'] ?? null,
                'credit_note_date' => $date->toDateString(),
                'reason' => $data['reason'],
                'status' => DocumentStatus::Draft,
                'created_by' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $creditNote->lines()->create($line);
            }

            self::syncTotals($creditNote);

            return $creditNote->fresh('lines');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function update(CreditNote $creditNote, array $data, User $actor): CreditNote
    {
        if (! $creditNote->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft credit notes can be edited.',
            ]);
        }

        $lines = self::prepareLines($data['lines'] ?? []);
        self::assertHeader($data);

        $date = Carbon::parse($data['credit_note_date'] ?? $creditNote->credit_note_date);

        return DB::transaction(function () use ($creditNote, $data, $lines, $date): CreditNote {
            $creditNote->update([
                'customer_id' => $data['customer_id'] ?? $creditNote->customer_id,
                'invoice_id' => $data['invoice_id'] ?? null,
                'credit_note_date' => $date->toDateString(),
                'reason' => $data['reason'],
            ]);

            $creditNote->lines()->delete();

            foreach ($lines as $line) {
                $creditNote->lines()->create($line);
            }

            self::syncTotals($creditNote);

            return $creditNote->fresh('lines');
        });
    }

    public static function post(CreditNote $creditNote, User $actor): CreditNote
    {
        AccountingPostingService::postCreditNote($creditNote, $actor);

        return $creditNote->fresh(['lines', 'journalEntry']);
    }

    public static function createForInvoice(Invoice $invoice, User $actor, array $data): CreditNote
    {
        return self::create(array_merge($data, [
            'customer_id' => $invoice->customer_id,
            'invoice_id' => $invoice->id,
            'credit_note_date' => $data['credit_note_date'] ?? now()->toDateString(),
            'reason' => $data['reason'] ?? 'Credit note against '.$invoice->number,
        ]), $actor);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private static function prepareLines(array $lines): array
    {
        $prepared = [];

        foreach ($lines as $line) {
            $quantity = max(0, (float) ($line['quantity'] ?? 0));
            $unitPrice = max(0, (float) ($line['unit_price'] ?? 0));

            if ($quantity <= 0 || $unitPrice <= 0) {
                continue;
            }

            $prepared[] = [
                'account_id' => $line['account_id'] ?? null,
                'description' => $line['description'] ?? 'Credit note line',
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'tax_rate' => max(0, (float) ($line['tax_rate'] ?? 0)),
            ];
        }

        if ($prepared === []) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one credit note line.',
            ]);
        }

        return $prepared;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function assertHeader(array $data): void
    {
        if (blank($data['customer_id'] ?? null)) {
            throw ValidationException::withMessages([
                'customer_id' => 'Select a customer for this credit note.',
            ]);
        }

        if (trim((string) ($data['reason'] ?? '')) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A credit note reason is required.',
            ]);
        }
    }

    public static function syncTotals(CreditNote $creditNote): void
    {
        $creditNote->load('lines');

        $creditNote->updateQuietly([
            'subtotal' => round((float) $creditNote->lines->sum('line_total'), 2),
            'tax_total' => round((float) $creditNote->lines->sum('tax_amount'), 2),
            'total' => round((float) $creditNote->lines->sum('line_total') + (float) $creditNote->lines->sum('tax_amount'), 2),
        ]);
    }
}
