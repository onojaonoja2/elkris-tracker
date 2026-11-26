<?php

namespace App\Filament\Resources\ReportSubscriptions\Pages;

use App\Filament\Resources\ReportSubscriptions\ReportSubscriptionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateReportSubscription extends CreateRecord
{
    protected static string $resource = ReportSubscriptionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['user_id'] = auth()->id();
        $data['created_by'] = auth()->id();

        return $data;
    }
}
