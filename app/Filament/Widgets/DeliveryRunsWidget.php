<?php

namespace App\Filament\Widgets;

use App\Enums\DeliveryRunStatus;
use App\Enums\DeliveryStopStatus;
use App\Filament\Resources\DeliveryRuns\DeliveryRunResource;
use App\Models\DeliveryRun;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class DeliveryRunsWidget extends TableWidget
{
    protected static ?string $heading = "Today's Delivery Runs";

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => DeliveryRun::query()
                ->whereDate('run_date', today())
                ->with(['driver', 'vehicle', 'deliveryRoute'])
                ->withCount([
                    'stops',
                    'stops as delivered_stops_count' => fn (Builder $query) => $query->where('status', DeliveryStopStatus::Delivered),
                ])
                ->orderBy('id'))
            ->columns([
                TextColumn::make('id')
                    ->label('Run #')
                    ->sortable(),

                TextColumn::make('driver.name')
                    ->label('Driver')
                    ->placeholder('Unassigned'),

                TextColumn::make('vehicle.plate_number')
                    ->label('Vehicle')
                    ->placeholder('Unassigned'),

                TextColumn::make('deliveryRoute.name')
                    ->label('Route')
                    ->placeholder('N/A'),

                TextColumn::make('status')
                    ->badge()
                    ->color(fn (DeliveryRunStatus $state): string => $state->color()),

                TextColumn::make('stops_count')
                    ->label('Stops'),

                TextColumn::make('delivered_stops_count')
                    ->label('Delivered'),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (DeliveryRun $record): string => DeliveryRunResource::getUrl('edit', ['record' => $record])),
            ])
            ->paginated(false)
            ->emptyStateHeading('No delivery runs scheduled for today')
            ->emptyStateDescription('Create a delivery run to start planning today’s deliveries.');
    }
}
