<?php

namespace Database\Seeders;

use App\Enums\AccountingPeriodStatus;
use App\Enums\AccountType;
use App\Enums\CashFlowCategory;
use App\Models\Account;
use App\Models\AccountingPeriod;
use Illuminate\Database\Seeder;

class FinanceChartOfAccountsSeeder extends Seeder
{
    public function run(): void
    {
        $accounts = [
            ['1000', 'Cash on Hand', AccountType::Asset, true, CashFlowCategory::Operating, 'Cash held at the office.'],
            ['1010', 'Bank Account', AccountType::Asset, true, CashFlowCategory::Operating, 'Primary bank account.'],
            ['1100', 'Accounts Receivable', AccountType::Asset, false, CashFlowCategory::Operating, 'Amounts owed by customers.'],
            ['1150', 'VAT Receivable', AccountType::Asset, false, CashFlowCategory::Operating, 'Input VAT recoverable.'],
            ['1200', 'Inventory', AccountType::Asset, false, CashFlowCategory::Operating, 'Finished goods and trading stock.'],
            ['1210', 'Raw Materials Inventory', AccountType::Asset, false, CashFlowCategory::Operating, 'Raw materials held for production.'],
            ['1220', 'Work in Progress', AccountType::Asset, false, CashFlowCategory::Operating, 'Production work in progress.'],
            ['1300', 'Prepayments', AccountType::Asset, false, CashFlowCategory::Operating, 'Prepaid expenses.'],
            ['1500', 'Fixed Assets', AccountType::Asset, false, CashFlowCategory::Investing, 'Property, plant and equipment.'],
            ['1510', 'Accumulated Depreciation', AccountType::Asset, false, CashFlowCategory::Operating, 'Accumulated depreciation on fixed assets.'],
            ['2000', 'Accounts Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'Amounts owed to suppliers.'],
            ['2050', 'Goods Received Not Invoiced', AccountType::Liability, false, CashFlowCategory::Operating, 'GRN accrual for goods received but not yet invoiced.'],
            ['2100', 'VAT Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'Output VAT due to tax authorities.'],
            ['2200', 'Accruals', AccountType::Liability, false, CashFlowCategory::Operating, 'Accrued expenses.'],
            ['2300', 'Loans Payable', AccountType::Liability, false, CashFlowCategory::Financing, 'Bank and related-party loans.'],
            ['2400', 'PAYE Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'Payroll tax due.'],
            ['2410', 'Pension Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'Employee and employer pension contributions due.'],
            ['2420', 'NHF Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'National Housing Fund contributions due.'],
            ['2430', 'NSITF Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'NSITF contributions due.'],
            ['2440', 'ITF Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'Industrial Training Fund contributions due.'],
            ['2450', 'Net Pay Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'Net salaries awaiting payment.'],
            ['2460', 'Withholding Tax Payable', AccountType::Liability, false, CashFlowCategory::Operating, 'WHT deducted from supplier payments.'],
            ['2470', 'Other Payroll Deductions', AccountType::Liability, false, CashFlowCategory::Operating, 'Other employee deductions payable.'],
            ['3000', 'Share Capital', AccountType::Equity, false, CashFlowCategory::Financing, 'Issued share capital.'],
            ['3100', 'Retained Earnings', AccountType::Equity, false, null, 'Accumulated retained earnings.'],
            ['4000', 'Sales Revenue', AccountType::Income, false, null, 'Revenue from sale of goods.'],
            ['4100', 'Other Income', AccountType::Income, false, null, 'Non-operating income.'],
            ['4200', 'Gain on Asset Disposal', AccountType::Income, false, null, 'Gain on disposal of fixed assets.'],
            ['5000', 'Cost of Goods Sold', AccountType::Expense, false, null, 'Cost of goods sold.'],
            ['5100', 'Purchases', AccountType::Expense, false, null, 'Purchases of trading stock.'],
            ['5200', 'Inventory Adjustments', AccountType::Expense, false, null, 'Stock write-offs and adjustments.'],
            ['6000', 'Operating Expenses', AccountType::Expense, false, null, 'General operating expenses.'],
            ['6100', 'Salaries and Wages', AccountType::Expense, false, null, 'Payroll costs.'],
            ['6120', 'Employer Statutory Contributions', AccountType::Expense, false, null, 'Employer pension, NSITF and ITF contributions.'],
            ['6200', 'Rent', AccountType::Expense, false, null, 'Rent and occupancy costs.'],
            ['6300', 'Utilities', AccountType::Expense, false, null, 'Power, water and internet.'],
            ['6400', 'Depreciation Expense', AccountType::Expense, false, null, 'Depreciation charge.'],
            ['6500', 'Bank Charges', AccountType::Expense, false, null, 'Bank and payment charges.'],
            ['6520', 'Loss on Asset Disposal', AccountType::Expense, false, null, 'Loss on disposal of fixed assets.'],
            ['6600', 'Professional Fees', AccountType::Expense, false, null, 'Legal and professional fees.'],
            ['6700', 'Transport and Logistics', AccountType::Expense, false, null, 'Freight and delivery costs.'],
            ['6800', 'Repairs and Maintenance', AccountType::Expense, false, null, 'Repairs and maintenance.'],
            ['6900', 'Marketing and Promotions', AccountType::Expense, false, null, 'Marketing and promotion costs.'],
            ['7000', 'Tax Expense', AccountType::Expense, false, null, 'Income and statutory tax expense.'],
        ];

        foreach ($accounts as [$code, $name, $type, $isCash, $cashFlowCategory, $description]) {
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
