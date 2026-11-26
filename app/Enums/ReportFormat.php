<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum ReportFormat: string implements HasLabel
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';

    public function getLabel(): string
    {
        return match ($this) {
            self::Csv => 'CSV',
            self::Xlsx => 'XLSX',
        };
    }

    public function extension(): string
    {
        return $this->value;
    }
}
