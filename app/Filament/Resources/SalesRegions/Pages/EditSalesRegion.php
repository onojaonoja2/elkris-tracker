<?php

namespace App\Filament\Resources\SalesRegions\Pages;

use App\Filament\Resources\SalesRegions\SalesRegionResource;
use App\Models\State;
use Filament\Resources\Pages\EditRecord;

class EditSalesRegion extends EditRecord
{
    protected static string $resource = SalesRegionResource::class;

    protected function afterSave(): void
    {
        $selectedStateIds = collect($this->data['states'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->all();

        State::query()
            ->where('sales_region_id', $this->record->id)
            ->when($selectedStateIds !== [], fn ($query) => $query->whereNotIn('id', $selectedStateIds))
            ->update(['sales_region_id' => null]);
    }
}
