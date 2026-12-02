<?php

namespace App\Support;

class BankStatementCsvTemplate
{
    public static function contents(): string
    {
        return implode("\n", [
            'date,description,reference,debit,credit',
            '01/12/2026,Customer transfer,TRF-001,,150000.00',
            '01/12/2026,Bank charges,CHG-001,250.00,',
            '02/12/2026,Supplier payment,PV-100,120000.00,',
            '',
        ]);
    }
}
