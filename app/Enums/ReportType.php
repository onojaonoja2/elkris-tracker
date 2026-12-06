<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ReportType: string implements HasLabel
{
    case SalesSummary = 'sales_summary';
    case FinanceProfitAndLoss = 'finance_profit_and_loss';
    case TrialBalance = 'trial_balance';
    case DebtorAgeing = 'debtor_ageing';
    case InventoryValuation = 'inventory_valuation';
    case OpenPurchaseOrders = 'open_purchase_orders';
    case DeliveryPerformance = 'delivery_performance';
    case ProductionVariance = 'production_variance';
    case PayrollSummary = 'payroll_summary';
    case VatReturn = 'vat_return';
    case WhtSchedule = 'wht_schedule';
    case FixedAssetRegister = 'fixed_asset_register';

    public function getLabel(): string
    {
        return match ($this) {
            self::SalesSummary => 'Sales Summary',
            self::FinanceProfitAndLoss => 'Profit & Loss',
            self::TrialBalance => 'Trial Balance',
            self::DebtorAgeing => 'Debtor Ageing',
            self::InventoryValuation => 'Inventory Valuation',
            self::OpenPurchaseOrders => 'Open Purchase Orders',
            self::DeliveryPerformance => 'Delivery Performance',
            self::ProductionVariance => 'Production Variance',
            self::PayrollSummary => 'Payroll Summary',
            self::VatReturn => 'VAT Return',
            self::WhtSchedule => 'WHT Schedule',
            self::FixedAssetRegister => 'Fixed Asset Register',
        };
    }

    public function slug(): string
    {
        return str_replace('_', '-', $this->value);
    }
}
