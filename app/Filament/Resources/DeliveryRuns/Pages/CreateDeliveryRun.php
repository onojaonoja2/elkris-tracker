<?php

namespace App\Filament\Resources\DeliveryRuns\Pages;

use App\Enums\DeliveryRunStatus;
use App\Filament\Resources\DeliveryRuns\DeliveryRunResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDeliveryRun extends CreateRecord
{
    protected static string $resource = DeliveryRunResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();
        $data['status'] = DeliveryRunStatus::Planned->value;

        return $data;
    }
}
