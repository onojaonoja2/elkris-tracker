<?php

namespace App\Services;

use App\Enums\AccountingPeriodStatus;
use App\Enums\AccountType;
use App\Enums\CashFlowCategory;
use App\Enums\JournalEntryStatus;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountingService
{
    /**
     * @return array<string, string>
     */
    public static function accountMap(): array
    {
        return config('finance.accounts', []);
    }

    public static function accountFor(string $key): ?Account
    {
        $code = config("finance.accounts.{$key}");

        if (blank($code)) {
            return null;
        }

        return Account::query()->where('code', $code)->first();
    }

    public static function configured(): bool
    {
        foreach (config('finance.required_accounts', []) as $key) {
            if (! self::accountFor($key)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function createEntry(array $data, ?User $actor = null): JournalEntry
    {
        $date = Carbon::parse($data['entry_date'] ?? now());
        self::assertPeriodOpen($date);

        $prepared = self::prepareLines($data['lines'] ?? [], $data['description'] ?? null);

        return DB::transaction(function () use ($data, $actor, $date, $prepared): JournalEntry {
            $post = (bool) ($data['post'] ?? true);

            $entry = JournalEntry::create([
                'reference' => $data['reference'] ?? DocumentNumberService::next('journal_entry', $date),
                'entry_date' => $date->toDateString(),
                'description' => $data['description'],
                'status' => JournalEntryStatus::Draft,
                'source_type' => $data['source_type'] ?? null,
                'source_id' => $data['source_id'] ?? null,
                'reversal_of_id' => $data['reversal_of_id'] ?? null,
                'created_by' => $actor?->id,
            ]);

            foreach ($prepared as $line) {
                $entry->lines()->create($line);
            }

            if ($post) {
                $entry->update([
                    'status' => JournalEntryStatus::Posted,
                    'posted_by' => $actor?->id,
                    'posted_at' => now(),
                ]);
            }

            return $entry->fresh(['lines.account']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function updateEntry(JournalEntry $entry, array $data, User $actor): JournalEntry
    {
        $entry->refresh()->load('lines');

        if (! $entry->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft journal entries can be edited.',
            ]);
        }

        $date = Carbon::parse($data['entry_date'] ?? $entry->entry_date);
        self::assertPeriodOpen($date);

        $prepared = self::prepareLines(
            $data['lines'] ?? $entry->lines->map(fn (JournalLine $line): array => [
                'account_id' => $line->account_id,
                'description' => $line->description,
                'debit' => $line->debit,
                'credit' => $line->credit,
                'party_type' => $line->party_type,
                'party_id' => $line->party_id,
            ])->all(),
            $data['description'] ?? $entry->description,
        );

        return DB::transaction(function () use ($entry, $data, $date, $prepared): JournalEntry {
            $entry->update([
                'reference' => $data['reference'] ?? $entry->reference,
                'entry_date' => $date->toDateString(),
                'description' => $data['description'] ?? $entry->description,
            ]);

            $entry->lines()->delete();

            foreach ($prepared as $line) {
                $entry->lines()->create($line);
            }

            return $entry->fresh(['lines.account']);
        });
    }

    public static function post(JournalEntry $entry, User $actor): JournalEntry
    {
        $entry->refresh()->load('lines');

        if (! $entry->isDraft()) {
            throw ValidationException::withMessages([
                'status' => 'Only draft journal entries can be posted.',
            ]);
        }

        if (! $entry->isBalanced()) {
            throw ValidationException::withMessages([
                'lines' => 'The journal entry is not balanced.',
            ]);
        }

        self::assertPeriodOpen(Carbon::parse($entry->entry_date));

        $entry->update([
            'status' => JournalEntryStatus::Posted,
            'posted_by' => $actor->id,
            'posted_at' => now(),
        ]);

        return $entry->fresh(['lines.account']);
    }

    public static function reverse(JournalEntry $entry, User $actor, string $reason): JournalEntry
    {
        if (! $actor->hasAnyRole(['admin', 'manager', 'general_manager'])) {
            throw ValidationException::withMessages([
                'status' => 'Only management can reverse a posted journal entry.',
            ]);
        }

        $entry->refresh()->load('lines');

        if (! $entry->isPosted()) {
            throw ValidationException::withMessages([
                'status' => 'Only posted journal entries can be reversed.',
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reversal reason is required.',
            ]);
        }

        return DB::transaction(function () use ($entry, $actor, $reason): JournalEntry {
            $reversal = self::createEntry([
                'entry_date' => now()->toDateString(),
                'description' => "Reversal of {$entry->reference}: {$reason}",
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
                'reversal_of_id' => $entry->id,
                'lines' => $entry->lines->map(fn (JournalLine $line): array => [
                    'account_id' => $line->account_id,
                    'description' => "Reversal of {$entry->reference}",
                    'debit' => $line->credit,
                    'credit' => $line->debit,
                    'party_type' => $line->party_type,
                    'party_id' => $line->party_id,
                ])->all(),
            ], $actor);

            $entry->update([
                'status' => JournalEntryStatus::Reversed,
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ]);

            return $reversal;
        });
    }

    /**
     * @return Collection<int, array{account: Account, debit: float, credit: float, balance: float}>
     */
    public static function trialBalance(CarbonInterface $from, CarbonInterface $to): Collection
    {
        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->whereIn('journal_entries.status', [
                JournalEntryStatus::Posted->value,
                JournalEntryStatus::Reversed->value,
            ])
            ->whereDate('journal_entries.entry_date', '>=', Carbon::parse($from)->toDateString())
            ->whereDate('journal_entries.entry_date', '<=', Carbon::parse($to)->toDateString())
            ->groupBy('journal_lines.account_id')
            ->orderBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit) as total_debit, SUM(journal_lines.credit) as total_credit')
            ->get();

        $accounts = Account::query()
            ->whereIn('id', $rows->pluck('account_id'))
            ->get()
            ->keyBy('id');

        return $rows
            ->map(function ($row) use ($accounts): ?array {
                $account = $accounts[$row->account_id] ?? null;

                if (! $account) {
                    return null;
                }

                return [
                    'account' => $account,
                    'debit' => round((float) $row->total_debit, 2),
                    'credit' => round((float) $row->total_credit, 2),
                    'balance' => round((float) $row->total_debit - (float) $row->total_credit, 2),
                ];
            })
            ->filter()
            ->sortBy(fn (array $row): string => $row['account']->code)
            ->values();
    }

    /**
     * @return array{opening_balance: float, lines: Collection<int, array<string, mixed>>, closing_balance: float}
     */
    public static function generalLedger(Account $account, CarbonInterface $from, CarbonInterface $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();

        $opening = self::accountBalance($account, $from->copy()->subSecond());

        $lines = JournalLine::query()
            ->with('journalEntry')
            ->where('account_id', $account->id)
            ->whereHas('journalEntry', function ($query) use ($from, $to): void {
                $query->whereIn('status', [
                    JournalEntryStatus::Posted->value,
                    JournalEntryStatus::Reversed->value,
                ])
                    ->whereDate('entry_date', '>=', $from->toDateString())
                    ->whereDate('entry_date', '<=', $to->toDateString());
            })
            ->get()
            ->sortBy(fn (JournalLine $line): array => [$line->journalEntry->entry_date?->timestamp, $line->journalEntry->id])
            ->values();

        $balance = $opening;

        $mapped = $lines->map(function (JournalLine $line) use (&$balance): array {
            $balance = round($balance + (float) $line->debit - (float) $line->credit, 2);

            return [
                'date' => $line->journalEntry->entry_date,
                'reference' => $line->journalEntry->reference,
                'description' => $line->description ?? $line->journalEntry->description,
                'debit' => round((float) $line->debit, 2),
                'credit' => round((float) $line->credit, 2),
                'balance' => $balance,
            ];
        });

        return [
            'opening_balance' => $opening,
            'lines' => $mapped,
            'closing_balance' => $balance,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function profitAndLoss(CarbonInterface $from, CarbonInterface $to): array
    {
        $trial = self::trialBalance($from, $to);

        $income = $trial
            ->filter(fn (array $row): bool => $row['account']->type === AccountType::Income)
            ->map(fn (array $row): array => [
                'account' => $row['account'],
                'amount' => round($row['credit'] - $row['debit'], 2),
            ])
            ->values();

        $expenses = $trial
            ->filter(fn (array $row): bool => $row['account']->type === AccountType::Expense)
            ->map(fn (array $row): array => [
                'account' => $row['account'],
                'amount' => round($row['debit'] - $row['credit'], 2),
            ])
            ->values();

        $totalIncome = round((float) $income->sum('amount'), 2);
        $totalExpenses = round((float) $expenses->sum('amount'), 2);

        return [
            'from' => Carbon::parse($from),
            'to' => Carbon::parse($to),
            'income' => $income,
            'expenses' => $expenses,
            'total_income' => $totalIncome,
            'total_expenses' => $totalExpenses,
            'net_profit' => round($totalIncome - $totalExpenses, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function balanceSheet(CarbonInterface $asOf): array
    {
        $asOf = Carbon::parse($asOf)->endOfDay();

        $rows = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->whereIn('journal_entries.status', [
                JournalEntryStatus::Posted->value,
                JournalEntryStatus::Reversed->value,
            ])
            ->whereDate('journal_entries.entry_date', '<=', $asOf->toDateString())
            ->whereIn('accounts.type', [
                AccountType::Asset->value,
                AccountType::Liability->value,
                AccountType::Equity->value,
            ])
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->selectRaw('accounts.id, accounts.code, accounts.name, accounts.type, SUM(journal_lines.debit) as total_debit, SUM(journal_lines.credit) as total_credit')
            ->get();

        $assets = collect();
        $liabilities = collect();
        $equity = collect();

        foreach ($rows as $row) {
            $type = AccountType::from($row->type);
            $net = round((float) $row->total_debit - (float) $row->total_credit, 2);

            $entry = [
                'code' => $row->code,
                'name' => $row->name,
                'amount' => $type === AccountType::Asset ? $net : round(-$net, 2),
            ];

            match ($type) {
                AccountType::Asset => $assets->push($entry),
                AccountType::Liability => $liabilities->push($entry),
                AccountType::Equity => $equity->push($entry),
                default => null,
            };
        }

        $income = round((float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->whereIn('journal_entries.status', [JournalEntryStatus::Posted->value, JournalEntryStatus::Reversed->value])
            ->whereDate('journal_entries.entry_date', '<=', $asOf->toDateString())
            ->where('accounts.type', AccountType::Income->value)
            ->sum('journal_lines.credit') - (float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->whereIn('journal_entries.status', [JournalEntryStatus::Posted->value, JournalEntryStatus::Reversed->value])
            ->whereDate('journal_entries.entry_date', '<=', $asOf->toDateString())
            ->where('accounts.type', AccountType::Income->value)
            ->sum('journal_lines.debit'), 2);

        $expenses = round((float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->whereIn('journal_entries.status', [JournalEntryStatus::Posted->value, JournalEntryStatus::Reversed->value])
            ->whereDate('journal_entries.entry_date', '<=', $asOf->toDateString())
            ->where('accounts.type', AccountType::Expense->value)
            ->sum('journal_lines.debit') - (float) DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->join('accounts', 'journal_lines.account_id', '=', 'accounts.id')
            ->whereIn('journal_entries.status', [JournalEntryStatus::Posted->value, JournalEntryStatus::Reversed->value])
            ->whereDate('journal_entries.entry_date', '<=', $asOf->toDateString())
            ->where('accounts.type', AccountType::Expense->value)
            ->sum('journal_lines.credit'), 2);

        $currentEarnings = round($income - $expenses, 2);

        if (abs($currentEarnings) >= 0.005) {
            $equity->push([
                'code' => '3999',
                'name' => 'Current Period Earnings',
                'amount' => $currentEarnings,
            ]);
        }

        $totalAssets = round((float) $assets->sum('amount'), 2);
        $totalLiabilities = round((float) $liabilities->sum('amount'), 2);
        $totalEquity = round((float) $equity->sum('amount'), 2);

        return [
            'as_of' => $asOf,
            'assets' => $assets->values(),
            'liabilities' => $liabilities->values(),
            'equity' => $equity->values(),
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'total_liabilities_and_equity' => round($totalLiabilities + $totalEquity, 2),
            'current_earnings' => $currentEarnings,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function cashFlow(CarbonInterface $from, CarbonInterface $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();
        $beforeFrom = $from->copy()->subSecond();

        $cashAccounts = Account::query()->where('is_cash', true)->get();

        $openingCash = round($cashAccounts->sum(fn (Account $account): float => self::accountBalance($account, $beforeFrom)), 2);
        $closingCash = round($cashAccounts->sum(fn (Account $account): float => self::accountBalance($account, $to)), 2);

        $profit = self::profitAndLoss($from, $to);
        $netProfit = (float) $profit['net_profit'];

        $sections = [
            CashFlowCategory::Operating->value => [],
            CashFlowCategory::Investing->value => [],
            CashFlowCategory::Financing->value => [],
        ];

        $balanceSheetAccounts = Account::query()
            ->whereIn('type', [
                AccountType::Asset->value,
                AccountType::Liability->value,
                AccountType::Equity->value,
            ])
            ->where('is_cash', false)
            ->orderBy('code')
            ->get();

        foreach ($balanceSheetAccounts as $account) {
            $category = $account->cash_flow_category?->value;

            if (! $category) {
                continue;
            }

            $opening = self::accountBalance($account, $beforeFrom);
            $closing = self::accountBalance($account, $to);
            $movement = round($closing - $opening, 2);

            if (abs($movement) < 0.005) {
                continue;
            }

            $cashImpact = $account->type === AccountType::Asset
                ? round(-$movement, 2)
                : $movement;

            $sections[$category][] = [
                'name' => $account->name,
                'amount' => $cashImpact,
            ];
        }

        $classifiedChange = round(
            $netProfit + collect($sections)->flatten(1)->sum('amount'),
            2,
        );

        $actualChange = round($closingCash - $openingCash, 2);
        $difference = round($actualChange - $classifiedChange, 2);

        if (abs($difference) >= 0.005) {
            $sections[CashFlowCategory::Operating->value][] = [
                'name' => 'Other movements',
                'amount' => $difference,
            ];
        }

        $sectionTotals = [];

        foreach ($sections as $key => $lines) {
            $sectionTotals[$key] = round((float) collect($lines)->sum('amount'), 2);
        }

        return [
            'from' => $from,
            'to' => $to,
            'net_profit' => $netProfit,
            'sections' => $sections,
            'section_totals' => $sectionTotals,
            'opening_cash' => $openingCash,
            'closing_cash' => $closingCash,
            'net_change' => $actualChange,
        ];
    }

    public static function accountBalance(Account $account, CarbonInterface $asOf): float
    {
        $balance = DB::table('journal_lines')
            ->join('journal_entries', 'journal_lines.journal_entry_id', '=', 'journal_entries.id')
            ->where('journal_lines.account_id', $account->id)
            ->whereIn('journal_entries.status', [
                JournalEntryStatus::Posted->value,
                JournalEntryStatus::Reversed->value,
            ])
            ->whereDate('journal_entries.entry_date', '<=', Carbon::parse($asOf)->toDateString())
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) - COALESCE(SUM(journal_lines.credit), 0) as balance')
            ->value('balance');

        return round((float) $balance, 2);
    }

    public static function periodIsOpenFor(CarbonInterface $date): bool
    {
        $period = AccountingPeriod::resolveFor($date);

        if (! $period) {
            return ! AccountingPeriod::query()->exists();
        }

        return $period->status === AccountingPeriodStatus::Open;
    }

    public static function assertPeriodOpen(CarbonInterface $date): void
    {
        $period = AccountingPeriod::resolveFor($date);

        if (! $period) {
            if (AccountingPeriod::query()->exists()) {
                throw ValidationException::withMessages([
                    'entry_date' => 'No accounting period covers '.Carbon::parse($date)->format('d/m/Y').'.',
                ]);
            }

            return;
        }

        if ($period->status !== AccountingPeriodStatus::Open) {
            throw ValidationException::withMessages([
                'entry_date' => "The accounting period {$period->name} is closed.",
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     * @return array<int, array<string, mixed>>
     */
    private static function prepareLines(array $lines, ?string $fallbackDescription): array
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages([
                'lines' => 'A journal entry requires at least two lines.',
            ]);
        }

        $prepared = [];
        $debitTotal = 0.0;
        $creditTotal = 0.0;

        foreach ($lines as $index => $line) {
            $account = self::resolveAccount($line);

            if (! $account || ! $account->is_active) {
                throw ValidationException::withMessages([
                    "lines.{$index}.account_id" => 'Select an active account for every journal line.',
                ]);
            }

            $debit = round(max(0, (float) ($line['debit'] ?? 0)), 2);
            $credit = round(max(0, (float) ($line['credit'] ?? 0)), 2);

            if ($debit <= 0 && $credit <= 0) {
                throw ValidationException::withMessages([
                    "lines.{$index}.debit" => 'Each journal line needs a debit or a credit amount.',
                ]);
            }

            if ($debit > 0 && $credit > 0) {
                throw ValidationException::withMessages([
                    "lines.{$index}.debit" => 'A journal line cannot contain both a debit and a credit.',
                ]);
            }

            $debitTotal += $debit;
            $creditTotal += $credit;

            $prepared[] = [
                'account_id' => $account->id,
                'description' => $line['description'] ?? $fallbackDescription,
                'debit' => $debit,
                'credit' => $credit,
                'party_type' => $line['party_type'] ?? null,
                'party_id' => $line['party_id'] ?? null,
            ];
        }

        if (abs($debitTotal - $creditTotal) >= 0.005) {
            throw ValidationException::withMessages([
                'lines' => 'The journal entry is not balanced. Debits and credits must be equal.',
            ]);
        }

        if ($debitTotal <= 0) {
            throw ValidationException::withMessages([
                'lines' => 'The journal entry must have a value greater than zero.',
            ]);
        }

        return $prepared;
    }

    /**
     * @param  array<string, mixed>  $line
     */
    private static function resolveAccount(array $line): ?Account
    {
        if (! empty($line['account_id'])) {
            return Account::query()->find($line['account_id']);
        }

        if (! empty($line['account_code'])) {
            return Account::query()->where('code', $line['account_code'])->first();
        }

        return null;
    }
}
