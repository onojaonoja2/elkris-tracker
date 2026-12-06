<?php

namespace App\Filament\Resources\DeliveryRuns\Pages;

use App\Filament\Resources\DeliveryRuns\DeliveryRunResource;
use App\Models\DeliveryRun;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDeliveryRun extends EditRecord
{
    protected static string $resource = DeliveryRunResource::class;

    public function getTitle(): string
    {
        return $this->getRecord()->canBeEdited() ? 'Edit Delivery Run' : 'View Delivery Run';
    }

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->visible(fn (DeliveryRun $record): bool => $record->isPlanned()),
        ];
    }

    public function getFormActions(): array
    {
        if (! $this->getRecord()->canBeEdited()) {
            return [];
        }

        return parent::getFormActions();
    }
}
