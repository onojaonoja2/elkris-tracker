<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Exports\CustomerExporter;
use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\ExportAction;
use Filament\Resources\Pages\ListRecords;

class ListCustomers extends ListRecords
{
    protected static string $resource = CustomerResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->hidden(fn () => auth()->user()->hasAnyRole(['sales', 'accountant', 'auditor', 'warehouse_manager'])),
            ExportAction::make()
                ->exporter(CustomerExporter::class),
            Action::make('import')
                ->label('Import Customers')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('warning')
                ->visible(fn () => auth()->user()->hasAnyRole(['admin', 'manager', 'lead', 'rep']))
                ->url(CustomerResource::getUrl('import')),
        ];
    }
}
