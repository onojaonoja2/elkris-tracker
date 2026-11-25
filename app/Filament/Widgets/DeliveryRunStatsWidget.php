<?php

namespace App\Filament\Widgets;

use App\Enums\DeliveryRunStatus;
use App\Enums\DeliveryStopStatus;
use App\Models\DeliveryRun;
use App\Models\DeliveryStop;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Livewire\Attributes\On;

class DeliveryRunStatsWidget extends BaseWidget
{
    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->isLogisticsManager() ?? false;
    }

    protected function getStats(): array
    {
        $todayRuns = DeliveryRun::query()->whereDate('run_date', today());

        $planned = (clone $todayRuns)->where('status', DeliveryRunStatus::Planned)->count();
        $inTransit = (clone $todayRuns)->where('status', DeliveryRunStatus::Dispatched)->count();
        $completed = (clone $todayRuns)->where('status', DeliveryRunStatus::Completed)->count();

        $problemStops = DeliveryStop::query()
            ->whereHas('deliveryRun', fn ($query) => $query->whereDate('run_date', today()))
            ->whereIn('status', [DeliveryStopStatus::Failed, DeliveryStopStatus::Returned])
            ->count();

        return [
            Stat::make('Planned Today', number_format($planned))
                ->description('Delivery runs awaiting dispatch')
                ->icon('heroicon-o-calendar-days')
                ->color('gray'),

            Stat::make('In Transit', number_format($inTransit))
                ->description('Dispatched delivery runs')
                ->icon('heroicon-o-truck')
                ->color('warning'),

            Stat::make('Completed Today', number_format($completed))
                ->description('Delivery runs completed')
                ->icon('heroicon-o-check-circle')
                ->color('success'),

            Stat::make('Failed / Returned Stops', number_format($problemStops))
                ->description('Stops requiring follow-up')
                ->icon('heroicon-o-exclamation-triangle')
                ->color($problemStops > 0 ? 'danger' : 'success'),
        ];
    }
}
