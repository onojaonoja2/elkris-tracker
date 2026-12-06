<?php

namespace App\Providers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\TrialOrder;
use App\Observers\CustomerObserver;
use App\Observers\OrderObserver;
use App\Observers\TrialOrderObserver;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Customer::observe(CustomerObserver::class);
        Order::observe(OrderObserver::class);
        TrialOrder::observe(TrialOrderObserver::class);

        CreateAction::configureUsing(function (CreateAction $action): void {
            $action->visible(function () use ($action): bool {
                $livewire = $action->getLivewire();

                if (! $livewire instanceof ListRecords) {
                    return true;
                }

                return $livewire::getResource()::canCreate();
            });
        });

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('api-login', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->ip()));
    }
}
