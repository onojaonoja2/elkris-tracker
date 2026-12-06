<?php

namespace App\Filament\Resources\LandedCosts\Pages;

use App\Filament\Resources\LandedCosts\LandedCostResource;
use App\Services\LandedCostService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateLandedCost extends CreateRecord
{
    protected static string $resource = LandedCostResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        return LandedCostService::create($data, auth()->user());
    }
}
