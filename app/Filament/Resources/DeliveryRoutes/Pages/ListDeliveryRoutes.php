<?php

namespace App\Filament\Resources\DeliveryRoutes\Pages;

use App\Filament\Resources\DeliveryRoutes\DeliveryRouteResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListDeliveryRoutes extends ListRecords
{
    protected static string $resource = DeliveryRouteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
