<?php

namespace App\Filament\Pages;

use App\Enums\PayrollRunStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\Employee;
use App\Models\PayrollRun;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class HrDashboard extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/hr-dashboard';

    protected static ?string $slug = 'hr-dashboard';

    protected static ?string $title = 'HR Dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = -2;

    protected static array $navigationRoles = [
        'hr',
    ];

    protected string $view = 'filament.pages.hr-dashboard';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->isHr();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /**
     * @return array<string, float|int>
     */
    public function summary(): array
    {
        $runs = $this->currentPeriodRuns();
        $approvedRuns = (clone $runs)
            ->whereIn('status', [PayrollRunStatus::Approved->value, PayrollRunStatus::Paid->value])
            ->get();

        return [
            'active_employees' => Employee::query()->active()->count(),
            'payroll_runs' => (clone $runs)->count(),
            'draft_runs' => (clone $runs)->where('status', PayrollRunStatus::Draft->value)->count(),
            'calculated_runs' => (clone $runs)->where('status', PayrollRunStatus::Calculated->value)->count(),
            'gross_total' => round((float) $approvedRuns->sum('gross_total'), 2),
            'paye_total' => round((float) $approvedRuns->sum('paye_total'), 2),
            'net_total' => round((float) $approvedRuns->sum('net_total'), 2),
            'employer_statutory_total' => round($approvedRuns->sum(
                fn (PayrollRun $run): float => (float) $run->pension_employer_total
                    + (float) $run->nsitf_total
                    + (float) $run->itf_total,
            ), 2),
        ];
    }

    /**
     * @return Collection<int, PayrollRun>
     */
    public function payrollRuns(): Collection
    {
        return $this->currentPeriodRuns()
            ->with(['creator', 'approver'])
            ->withCount('items')
            ->orderByDesc('period_end')
            ->limit(12)
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('employees')
                ->label('Manage Employees')
                ->icon('heroicon-o-users')
                ->color('gray')
                ->url(fn (): string => EmployeeResource::getUrl('index')),
            Action::make('payroll')
                ->label('Open Payroll')
                ->icon('heroicon-o-banknotes')
                ->color('info')
                ->url(fn (): string => PayrollRunResource::getUrl('index')),
            Action::make('runPayroll')
                ->label('Run Payroll')
                ->icon('heroicon-o-plus')
                ->color('success')
                ->url(fn (): string => PayrollRunResource::getUrl('create')),
        ];
    }

    private function currentPeriodRuns(): Builder
    {
        return PayrollRun::query()
            ->whereDate('period_start', '<=', now()->endOfMonth()->toDateString())
            ->whereDate('period_end', '>=', now()->startOfMonth()->toDateString());
    }
}
