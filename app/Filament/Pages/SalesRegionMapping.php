<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\SalesRegion;
use App\Models\State;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class SalesRegionMapping extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/sales-region-mapping';

    protected static ?string $slug = 'sales-region-mapping';

    protected static ?string $title = 'Sales Region Mapping';

    protected static ?string $navigationLabel = 'Sales Region Mapping';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?int $navigationSort = 117;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
    ];

    protected string $view = 'filament.pages.sales-region-mapping';

    /**
     * @var array<int, string>
     */
    public array $mapping = [];

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(['admin', 'general_manager']);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function mount(): void
    {
        $this->loadMapping();
    }

    public function save(): void
    {
        $validRegionIds = SalesRegion::query()->pluck('id')->map(fn ($id): string => (string) $id)->all();

        foreach ($this->mapping as $stateId => $salesRegionId) {
            if ($salesRegionId !== '' && $salesRegionId !== null && ! in_array((string) $salesRegionId, $validRegionIds, true)) {
                continue;
            }

            State::query()
                ->whereKey((int) $stateId)
                ->update(['sales_region_id' => $salesRegionId !== '' ? (int) $salesRegionId : null]);
        }

        $this->loadMapping();

        Notification::make()->success()->title('Sales region mapping saved')->send();
    }

    public function applyDefaultMapping(): void
    {
        $northId = SalesRegion::query()->where('code', 'NORTH')->value('id');
        $southId = SalesRegion::query()->where('code', 'SOUTH')->value('id');

        if (! $northId || ! $southId) {
            Notification::make()->danger()->title('Create the North and South sales regions first')->send();

            return;
        }

        $northCodes = ['NC', 'NE', 'NW'];

        State::query()
            ->with('region')
            ->get()
            ->each(function (State $state) use ($northCodes, $northId, $southId): void {
                $state->update([
                    'sales_region_id' => in_array($state->region?->code, $northCodes, true) ? $northId : $southId,
                ]);
            });

        $this->loadMapping();

        Notification::make()->success()->title('Default North/South mapping applied')->send();
    }

    /**
     * @return array<int, SalesRegion>
     */
    public function salesRegions(): array
    {
        return SalesRegion::query()->orderBy('name')->get()->all();
    }

    /**
     * @return array<int, State>
     */
    public function states(): array
    {
        return State::query()->with('region')->orderBy('name')->get()->all();
    }

    private function loadMapping(): void
    {
        $this->mapping = State::query()
            ->pluck('sales_region_id', 'id')
            ->map(fn ($id): string => $id !== null ? (string) $id : '')
            ->all();
    }
}
