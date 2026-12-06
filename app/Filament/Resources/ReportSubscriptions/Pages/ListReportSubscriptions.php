<?php

namespace App\Filament\Resources\ReportSubscriptions\Pages;

use App\Filament\Resources\ReportSubscriptions\ReportSubscriptionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListReportSubscriptions extends ListRecords
{
    protected static string $resource = ReportSubscriptionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
