<?php

namespace App\Filament\Resources\SalesRegions\Pages;

use App\Filament\Resources\SalesRegions\SalesRegionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSalesRegions extends ListRecords
{
    protected static string $resource = SalesRegionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
