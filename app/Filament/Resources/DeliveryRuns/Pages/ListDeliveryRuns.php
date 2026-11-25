<?php

namespace App\Filament\Resources\DeliveryRuns\Pages;

use App\Filament\Resources\DeliveryRuns\DeliveryRunResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDeliveryRuns extends ListRecords
{
    protected static string $resource = DeliveryRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
