<?php

namespace App\Filament\Widgets;

use App\Models\User;
use App\Services\CsrReconciliationExporter;
use App\Services\CsrReconciliationService;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class CsrReconciliationWidget extends TableWidget
{
    protected static ?string $heading = 'Issued vs Sold vs Returned';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->canViewCsrReconciliation() ?? false;
    }

    public function table(Table $table): Table
    {
        $rows = CsrReconciliationService::summaryMap();

        $value = function (User $record, string $key) use ($rows): float {
            return (float) ($rows[$record->getKey()][$key] ?? 0);
        };

        return $table
            ->query(fn (): Builder => User::query()
                ->where('role', 'community_sales_representative')
                ->with('state')
                ->orderBy('name'))
            ->columns([
                TextColumn::make('name')
                    ->label('CSR')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                TextColumn::make('state.name')
                    ->label('State')
                    ->placeholder('N/A'),

                TextColumn::make('issued')
                    ->label('Issued')
                    ->state(fn (User $record): float => $value($record, 'issued'))
                    ->numeric(decimalPlaces: 0),

                TextColumn::make('in_transit')
                    ->label('In Transit')
                    ->state(fn (User $record): float => $value($record, 'in_transit'))
                    ->numeric(decimalPlaces: 0)
                    ->toggleable(),

                TextColumn::make('sold')
                    ->label('Sold')
                    ->state(fn (User $record): float => $value($record, 'sold'))
                    ->numeric(decimalPlaces: 0),

                TextColumn::make('returned')
                    ->label('Returned')
                    ->state(fn (User $record): float => $value($record, 'returned'))
                    ->numeric(decimalPlaces: 0),

                TextColumn::make('expected')
                    ->label('Expected Stock')
                    ->state(fn (User $record): float => $value($record, 'expected'))
                    ->numeric(decimalPlaces: 0)
                    ->weight('bold'),

                TextColumn::make('actual')
                    ->label('Actual Stock')
                    ->state(fn (User $record): float => $value($record, 'actual'))
                    ->numeric(decimalPlaces: 0)
                    ->weight('bold'),

                TextColumn::make('variance')
                    ->label('Variance')
                    ->state(fn (User $record): float => $value($record, 'variance'))
                    ->numeric(decimalPlaces: 0)
                    ->weight('bold')
                    ->color(fn (User $record): string => match (true) {
                        $value($record, 'variance') == 0.0 => 'success',
                        $value($record, 'variance') > 0 => 'warning',
                        default => 'danger',
                    }),

                TextColumn::make('variance_state')
                    ->label('Status')
                    ->badge()
                    ->state(fn (User $record): string => match (true) {
                        $value($record, 'variance') == 0.0 => 'Balanced',
                        $value($record, 'variance') > 0 => 'Excess',
                        default => 'Shortfall',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Balanced' => 'success',
                        'Excess' => 'warning',
                        default => 'danger',
                    }),
            ])
            ->headerActions([
                Action::make('exportReconciliation')
                    ->label('Export XLSX')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('info')
                    ->action(fn () => CsrReconciliationExporter::xlsx($rows)),
            ])
            ->defaultSort('name')
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No community sales representatives')
            ->emptyStateDescription('Create a CSR account to track issued, sold and returned stock.');
    }
}
