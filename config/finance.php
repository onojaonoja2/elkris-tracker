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
        'accounts_payable' => '2000',
        'goods_received_not_invoiced' => '2050',
        'vat_payable' => '2100',
        'accruals' => '2200',
        'share_capital' => '3000',
        'retained_earnings' => '3100',
        'sales_revenue' => '4000',
        'other_income' => '4100',
        'cost_of_goods_sold' => '5000',
        'purchases' => '5100',
        'operating_expenses' => '6000',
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
    ],

];
