<?php

namespace App\Filament\Resources\BankStatementLines\Pages;

use App\Filament\Resources\BankStatementLines\BankStatementLineResource;
use App\Filament\Widgets\BankReconciliationStatsWidget;
use Filament\Resources\Pages\ListRecords;

class ListBankStatementLines extends ListRecords
{
    protected static string $resource = BankStatementLineResource::class;

    protected function getHeaderWidgets(): array
    {
        return [
            BankReconciliationStatsWidget::class,
        ];
    }
}
