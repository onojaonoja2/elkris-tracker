<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\AssetDepreciation;
use App\Services\DepreciationService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DepreciationSchedule extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/depreciation-schedule';

    protected static ?string $slug = 'depreciation-schedule';

    protected static ?string $title = 'Depreciation Schedule';

    protected static ?string $navigationLabel = 'Depreciation Schedule';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static ?int $navigationSort = 128;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    protected string $view = 'filament.pages.depreciation-schedule';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->canAccessFinance();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && ! auth()->user()->hasRole('supervisor');
    }

    public function mount(): void
    {
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->toDateString();
    }

    /**
     * @return array{from: Carbon, to: Carbon}
     */
    private function period(): array
    {
        try {
            $from = Carbon::parse($this->from ?: now()->startOfYear());
            $to = Carbon::parse($this->to ?: now());
        } catch (\Throwable) {
            $from = now()->startOfYear();
            $to = now();
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @return Collection<int, AssetDepreciation>
     */
    public function rows(): Collection
    {
        $period = $this->period();

        return AssetDepreciation::query()
            ->whereDate('period_start', '>=', $period['from']->toDateString())
            ->whereDate('period_start', '<=', $period['to']->toDateString())
            ->with(['asset', 'journalEntry'])
            ->orderByDesc('period_start')
            ->orderBy('fixed_asset_id')
            ->get();
    }

    /**
     * @return array<string, float|int>
     */
    public function summary(): array
    {
        $rows = $this->rows();

        return [
            'assets' => $rows->pluck('fixed_asset_id')->unique()->count(),
            'total' => round((float) $rows->sum('amount'), 2),
            'posted' => $rows->whereNotNull('journal_entry_id')->count(),
            'pending' => $rows->whereNull('journal_entry_id')->count(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('run')
                ->label('Run Depreciation')
                ->icon('heroicon-o-play')
                ->color('success')
                ->form([
                    DatePicker::make('period_start')
                        ->default(now()->startOfMonth())
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),
                    DatePicker::make('period_end')
                        ->default(now()->endOfMonth())
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),
                ])
                ->requiresConfirmation()
                ->action(function (array $data): void {
                    try {
                        $result = DepreciationService::run(
                            $data['period_start'],
                            $data['period_end'],
                            auth()->user(),
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Depreciation could not be run')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Depreciation posted')
                        ->body("{$result['assets']} asset(s) depreciated by ₦".number_format($result['total'], 2).'.')
                        ->send();
                }),
            Action::make('export')
                ->label('Export CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    private function export(): StreamedResponse
    {
        $rows = $this->rows();

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Asset Code', 'Asset', 'Period Start', 'Period End', 'Depreciation', 'Accumulated', 'Journal', 'Posted At']);

            foreach ($rows as $row) {
                fputcsv($handle, [
                    $row->asset?->code,
                    $row->asset?->name,
                    $row->period_start?->format('d/m/Y'),
                    $row->period_end?->format('d/m/Y'),
                    $row->amount,
                    $row->accumulated_after,
                    $row->journalEntry?->reference,
                    $row->posted_at?->format('d/m/Y H:i'),
                ]);
            }

            fclose($handle);
        }, 'depreciation-schedule-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
