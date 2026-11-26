<?php

namespace App\Filament\Resources\LandedCosts\Pages;

use App\Enums\LandedCostStatus;
use App\Filament\Resources\LandedCosts\LandedCostResource;
use App\Services\LandedCostService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewLandedCost extends ViewRecord
{
    protected static string $resource = LandedCostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('post')
                ->label('Post Landed Cost')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => $this->record->status === LandedCostStatus::Draft)
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        LandedCostService::post($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Landed cost could not be posted')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Landed cost posted')->send();
                }),
        ];
    }
}
