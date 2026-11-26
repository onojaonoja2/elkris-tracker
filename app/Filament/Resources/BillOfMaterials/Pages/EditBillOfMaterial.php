<?php

namespace App\Filament\Resources\BillOfMaterials\Pages;

use App\Filament\Resources\BillOfMaterials\BillOfMaterialResource;
use App\Services\BillOfMaterialService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditBillOfMaterial extends EditRecord
{
    protected static string $resource = BillOfMaterialResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return BillOfMaterialService::update($record, $data, auth()->user());
    }
}
