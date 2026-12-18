<?php

namespace Database\Seeders;

use App\Enums\AccountingPeriodStatus;
use App\Models\Account;
use App\Models\AccountingPeriod;
use App\Support\FinanceAccountCatalog;
use Illuminate\Database\Seeder;

class FinanceChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (FinanceAccountCatalog::accounts() as [$code, $name, $type, $isCash, $cashFlowCategory, $description]) {
            Account::query()->updateOrCreate(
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

        $this->seedPeriods();
    }

    private function seedPeriods(): void
    {
        if (AccountingPeriod::query()->exists()) {
            return;
        }

        $year = now()->year;

        for ($month = 1; $month <= 12; $month++) {
            $start = now()->setYear($year)->setMonth($month)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            AccountingPeriod::create([
                'name' => $start->format('F Y'),
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'status' => AccountingPeriodStatus::Open,
            ]);
        }
    }
}
