<?php

namespace App\Services;

use App\Enums\AccountingPeriodStatus;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Support\FinanceAccountCatalog;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceSetupService
{
    /**
     * Ensure every standard chart-of-accounts entry exists without overwriting
     * accounts that finance users have already customised.
     */
    public static function ensureAccounts(): void
    {
        foreach (FinanceAccountCatalog::accounts() as [$code, $name, $type, $isCash, $cashFlowCategory, $description]) {
            Account::query()->firstOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'type' => $type,
                    'is_active' => true,
                    'is_cash' => $isCash,
                    'cash_flow_category' => $cashFlowCategory?->value,
                    'is_system' => true,
                    'description' => $description,
                ],
            );
        }
    }

    /**
     * Return the accounting period covering the given date, creating an open
     * monthly period when no period exists for that month.
     */
    public static function ensurePeriodFor(CarbonInterface|string $date): AccountingPeriod
    {
        $date = Carbon::parse($date);

        $existing = AccountingPeriod::query()->forDate($date)->first();

        if ($existing) {
            return $existing;
        }

        $start = $date->copy()->startOfMonth();
        $end = $date->copy()->endOfMonth();

        return DB::transaction(function () use ($start, $end): AccountingPeriod {
            $locked = AccountingPeriod::query()->forDate($start)->lockForUpdate()->first();

            if ($locked) {
                return $locked;
            }

            return AccountingPeriod::create([
                'name' => $start->format('F Y'),
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'status' => AccountingPeriodStatus::Open,
                'notes' => 'Created automatically for staff-raised order invoicing.',
            ]);
        });
    }

    public static function ensurePostingReadyFor(CarbonInterface|string $date): void
    {
        self::ensureAccounts();

        $period = self::ensurePeriodFor($date);

        if (! $period->isOpen()) {
            throw ValidationException::withMessages([
                'entry_date' => "The accounting period {$period->name} is closed.",
            ]);
        }

        if (! AccountingService::configured()) {
            throw ValidationException::withMessages([
                'status' => 'The chart of accounts is not fully configured.',
            ]);
        }
    }
}
