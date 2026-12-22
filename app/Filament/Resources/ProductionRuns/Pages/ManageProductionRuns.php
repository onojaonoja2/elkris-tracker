<?php

namespace App\Filament\Resources\ProductionRuns\Pages;

use App\Filament\Resources\ProductionRuns\ProductionRunResource;
use App\Models\ProductionRun;
use App\Services\ProductionRunService;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Validation\ValidationException;

class ManageProductionRuns extends ManageRecords
{
    protected static string $resource = ProductionRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('New Production Run')
                ->modalHeading('Create Production Run')
                ->modalSubmitActionLabel('Create Production Run')
                ->mutateFormDataUsing(function (array $data): array {
                    $data['created_by'] = auth()->id();

                    return $data;
                })
                ->using(function (array $data): ProductionRun {
                    try {
                        return ProductionRunService::create($data);
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->danger()
                            ->title('Production run not created')
                            ->body($e->validator->errors()->first() ?: $e->getMessage())
                            ->persistent()
                            ->send();

                        throw $e;
                    }
                })
                ->successNotification(function (Notification $notification, ProductionRun $record): Notification {
                    $details = $record->work_order_number
                        ? "Production run #{$record->id} was created with work order {$record->work_order_number}."
                        : "Production run #{$record->id} was created.";

                    return $notification
                        ->title('Production run created successfully')
                        ->body("{$details} Raw material stock has been deducted.");
                }),
        ];
    }
}
