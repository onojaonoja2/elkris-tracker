<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Automatic Posting
    |--------------------------------------------------------------------------
    |
    | When enabled, operational events such as approved sales records and
    | credit collections are posted to the ledger automatically once the
    | chart of accounts has been configured.
    |
    */

    'auto_post' => env('FINANCE_AUTO_POST', true),

    /*
    |--------------------------------------------------------------------------
    | Finance Approval Thresholds
    |--------------------------------------------------------------------------
    |
    | Accountants can approve or post finance records up to these values.
    | Above the threshold the action requires a General Accountant, Auditor,
    | General Manager or Admin.
    |
    */

    'stock_adjustment_approval_threshold' => env('FINANCE_STOCK_ADJUSTMENT_APPROVAL_THRESHOLD', 1000000),

    'payment_voucher_approval_threshold' => env('FINANCE_PAYMENT_VOUCHER_APPROVAL_THRESHOLD', 1000000),

    'payroll_approval_threshold' => env('FINANCE_PAYROLL_APPROVAL_THRESHOLD', 5000000),

    /*
    |--------------------------------------------------------------------------
    | Default Account Mapping
    |--------------------------------------------------------------------------
    |
    | These account codes are seeded by FinanceChartOfAccountsSeeder and are
    | used by the posting service. Override the codes here if the company
    | adopts a different chart of accounts.
    |
    */

    'accounts' => [
        'cash' => '1000',
        'bank' => '1010',
        'accounts_receivable' => '1100',
        'vat_receivable' => '1150',
        'inventory' => '1200',
        'raw_materials_inventory' => '1210',
        'work_in_progress' => '1220',
        'inventory_adjustments' => '5200',
        'fixed_assets' => '1500',
        'accumulated_depreciation' => '1510',
        'accounts_payable' => '2000',
        'goods_received_not_invoiced' => '2050',
        'vat_payable' => '2100',
        'accruals' => '2200',
        'paye_payable' => '2400',
        'pension_payable' => '2410',
        'nhf_payable' => '2420',
        'nsitf_payable' => '2430',
        'itf_payable' => '2440',
        'net_pay_payable' => '2450',
        'wht_payable' => '2460',
        'other_payroll_deductions' => '2470',
        'share_capital' => '3000',
        'retained_earnings' => '3100',
        'sales_revenue' => '4000',
        'other_income' => '4100',
        'gain_on_disposal' => '4200',
        'cost_of_goods_sold' => '5000',
        'purchases' => '5100',
        'operating_expenses' => '6000',
        'salaries_and_wages' => '6100',
        'employer_statutory_expense' => '6120',
        'depreciation_expense' => '6400',
        'loss_on_disposal' => '6520',
    ],

    'required_accounts' => [
        'cash',
        'bank',
        'accounts_receivable',
        'accounts_payable',
        'goods_received_not_invoiced',
        'sales_revenue',
        'vat_payable',
        'retained_earnings',
    ],

    'document_prefixes' => [
        'journal_entry' => 'JV',
        'sales_invoice' => 'INV',
        'purchase_invoice' => 'PINV',
        'credit_note' => 'CN',
        'receipt_voucher' => 'RV',
        'payment_voucher' => 'PV',
        'delivery_note' => 'DN',
        'payroll_run' => 'PAY',
        'opening_balance' => 'OB',
    ],

];
