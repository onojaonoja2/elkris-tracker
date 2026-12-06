<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\BillOfMaterial;
use App\Models\ProductionRun;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductionCosting extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/production-costing';

    protected static ?string $slug = 'production-costing';

    protected static ?string $title = 'Production Costing';

    protected static ?string $navigationLabel = 'Production Costing';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 123;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'production_management',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    protected string $view = 'filament.pages.production-costing';

    public string $tab = 'variance';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole([
            'admin', 'general_manager', 'manager', 'production_management', 'accountant', 'general_accountant',
            'auditor',
        ]);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['variance', 'boms'], true) ? $tab : 'variance';
    }

    /**
     * @return Collection<int, ProductionRun>
     */
    public function runs(): Collection
    {
        return ProductionRun::query()
            ->with(['billOfMaterial', 'productType'])
            ->orderByDesc('production_date')
            ->get();
    }

    /**
     * @return Collection<int, BillOfMaterial>
     */
    public function boms(): Collection
    {
        return BillOfMaterial::query()->with('items.rawMaterial')->orderBy('name')->get();
    }

    /**
     * @return array{standard: float, actual: float, variance: float, runs: int}
     */
    public function summary(): array
    {
        $runs = $this->runs();

        return [
            'standard' => round((float) $runs->sum('standard_cost'), 2),
            'actual' => round((float) $runs->sum('total_cost'), 2),
            'variance' => round((float) $runs->sum('variance'), 2),
            'runs' => $runs->count(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    private function export(): StreamedResponse
    {
        return response()->streamDownload(function (): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Work Order', 'Output', 'Standard Cost', 'Actual Cost', 'Variance']);

            foreach ($this->runs() as $run) {
                fputcsv($handle, [
                    $run->work_order_number ?? $run->id,
                    $run->output_name,
                    (float) $run->standard_cost,
                    (float) $run->total_cost,
                    (float) $run->variance,
                ]);
            }

            fclose($handle);
        }, 'production-costing-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
