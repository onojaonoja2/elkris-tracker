<?php

namespace App\Services;

use App\Enums\BankStatementLineStatus;
use App\Enums\JournalEntryStatus;
use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BankReconciliationService
{
    /**
     * @return array<string, float|int>
     */
    public static function summary(Account $bankAccount, CarbonInterface $from, CarbonInterface $to): array
    {
        $lines = BankStatementLine::query()
            ->where('bank_account_id', $bankAccount->id)
            ->whereDate('statement_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('statement_date', '<=', Carbon::parse($to)->toDateString())
            ->get();

        $unmatched = $lines->where('status', BankStatementLineStatus::Unmatched);
        $matched = $lines->where('status', BankStatementLineStatus::Matched);

        $statementMovement = round($lines->sum(fn (BankStatementLine $line): float => $line->signedAmount()), 2);
        $unmatchedNet = round($unmatched->sum(fn (BankStatementLine $line): float => $line->signedAmount()), 2);
        $bookBalance = AccountingService::accountBalance($bankAccount, Carbon::parse($to)->endOfDay());

        return [
            'book_balance' => $bookBalance,
            'statement_movement' => $statementMovement,
            'unmatched_net' => $unmatchedNet,
            'reconciled_balance' => round($bookBalance - $unmatchedNet, 2),
            'matched_count' => $matched->count(),
            'unmatched_count' => $unmatched->count(),
            'unmatched_deposits' => round((float) $unmatched->filter(fn (BankStatementLine $line): bool => $line->isDeposit())->sum('amount'), 2),
            'unmatched_withdrawals' => round((float) $unmatched->filter(fn (BankStatementLine $line): bool => ! $line->isDeposit())->sum('amount'), 2),
        ];
    }

    /**
     * @return Collection<int, JournalLine>
     */
    public static function candidateJournalLines(BankStatementLine $statementLine): Collection
    {
        $isDeposit = $statementLine->isDeposit();
        $amount = round((float) $statementLine->amount, 2);

        return JournalLine::query()
            ->with('journalEntry')
            ->where('account_id', $statementLine->bank_account_id)
            ->whereHas('journalEntry', function ($query): void {
                $query->whereIn('status', [
                    JournalEntryStatus::Posted->value,
                    JournalEntryStatus::Reversed->value,
                ]);
            })
            ->where($isDeposit ? 'debit' : 'credit', $amount)
            ->whereNotIn('id', BankStatementLine::query()
                ->whereNotNull('matched_journal_line_id')
                ->pluck('matched_journal_line_id'))
            ->orderByDesc('id')
            ->limit(50)
            ->get();
    }

    public static function match(BankStatementLine $statementLine, JournalLine $journalLine, User $actor): void
    {
        if ($statementLine->status !== BankStatementLineStatus::Unmatched) {
            throw ValidationException::withMessages([
                'status' => 'Only unmatched statement lines can be reconciled.',
            ]);
        }

        if ($journalLine->account_id !== $statementLine->bank_account_id) {
            throw ValidationException::withMessages([
                'journal_line_id' => 'The selected journal line does not belong to this bank account.',
            ]);
        }

        if (! $journalLine->journalEntry?->isPosted() && ! $journalLine->journalEntry?->isReversed()) {
            throw ValidationException::withMessages([
                'journal_line_id' => 'Only posted journal lines can be reconciled.',
            ]);
        }

        $expectedField = $statementLine->isDeposit() ? 'debit' : 'credit';

        if (abs((float) $journalLine->{$expectedField} - (float) $statementLine->amount) >= 0.005) {
            throw ValidationException::withMessages([
                'journal_line_id' => 'The statement line amount does not match the journal line.',
            ]);
        }

        if (BankStatementLine::query()->where('matched_journal_line_id', $journalLine->id)->exists()) {
            throw ValidationException::withMessages([
                'journal_line_id' => 'This journal line has already been reconciled.',
            ]);
        }

        $statementLine->update([
            'status' => BankStatementLineStatus::Matched,
            'matched_journal_line_id' => $journalLine->id,
            'matched_at' => now(),
            'matched_by' => $actor->id,
        ]);
    }

    public static function unmatch(BankStatementLine $statementLine): void
    {
        if ($statementLine->status !== BankStatementLineStatus::Matched) {
            throw ValidationException::withMessages([
                'status' => 'Only matched statement lines can be unmatched.',
            ]);
        }

        $statementLine->update([
            'status' => BankStatementLineStatus::Unmatched,
            'matched_journal_line_id' => null,
            'matched_at' => null,
            'matched_by' => null,
        ]);
    }

    public static function importCsv(Account $bankAccount, string $contents, User $actor): int
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);

        $header = fgetcsv($stream);
        $header = array_map(fn ($value): string => strtolower(trim((string) $value)), $header ?: []);
        $imported = 0;

        DB::transaction(function () use ($stream, $header, $bankAccount, $actor, &$imported): void {
            while (($row = fgetcsv($stream)) !== false) {
                $data = array_combine($header, array_map(fn ($value): string => trim((string) $value), $row));

                if (! $data || blank($data['date'] ?? null) || blank($data['amount'] ?? null)) {
                    continue;
                }

                $type = strtolower($data['type'] ?? '');
                $isDeposit = in_array($type, ['credit', 'deposit', 'inflow', 'cr'], true);
                $amount = abs((float) $data['amount']);

                if ($amount <= 0) {
                    continue;
                }

                BankStatementLine::create([
                    'bank_account_id' => $bankAccount->id,
                    'statement_date' => Carbon::parse($data['date'])->toDateString(),
                    'description' => $data['description'] ?? 'Bank statement line',
                    'reference' => $data['reference'] ?? null,
                    'type' => $isDeposit ? 'credit' : 'debit',
                    'amount' => $amount,
                    'status' => BankStatementLineStatus::Unmatched,
                    'imported_by' => $actor->id,
                ]);

                $imported++;
            }
        });

        fclose($stream);

        return $imported;
    }
}
