<?php

namespace App\Filament\Widgets;

use App\Models\Customer;
use App\Services\CustomerStatementExporter;
use App\Services\CustomerStatementService;
use App\Services\DebtorAgeingService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Livewire\Attributes\On;

class DebtorAgeingWidget extends TableWidget
{
    protected static ?string $heading = 'Debtor Ageing (as at today)';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public function table(Table $table): Table
    {
        $asOf = now();
        $ageing = [];

        $resolveAgeing = function (Customer $customer) use (&$ageing, $asOf): array {
            return $ageing[$customer->getKey()] ??= DebtorAgeingService::customerAgeing(
                $customer,
                $asOf,
                $customer->creditSales,
            );
        };

        return $table
            ->query(fn (): Builder => Customer::query()
                ->whereHas('creditSales', fn (Builder $query) => DebtorAgeingService::applyOutstandingScope($query))
                ->with(['creditSales' => function ($query) use ($asOf): void {
                    DebtorAgeingService::applyOutstandingScope($query);
                    DebtorAgeingService::withCollectedTotal($query, $asOf);
                }])
                ->orderBy('customer_name'))
            ->columns([
                TextColumn::make('customer_name')
                    ->label('Customer')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('phone_number')
                    ->label('Phone')
                    ->searchable()
                    ->placeholder('N/A'),

                TextColumn::make('current')
                    ->label('Current')
                    ->state(fn (Customer $record): float => $resolveAgeing($record)['current'])
                    ->money('NGN')
                    ->toggleable(),

                TextColumn::make('days_0_30')
                    ->label('0-30 Days')
                    ->state(fn (Customer $record): float => $resolveAgeing($record)['days_0_30'])
                    ->money('NGN')
                    ->toggleable(),

                TextColumn::make('days_31_60')
                    ->label('31-60 Days')
                    ->state(fn (Customer $record): float => $resolveAgeing($record)['days_31_60'])
                    ->money('NGN')
                    ->toggleable(),

                TextColumn::make('days_61_90')
                    ->label('61-90 Days')
                    ->state(fn (Customer $record): float => $resolveAgeing($record)['days_61_90'])
                    ->money('NGN')
                    ->toggleable(),

                TextColumn::make('days_90_plus')
                    ->label('90+ Days')
                    ->state(fn (Customer $record): float => $resolveAgeing($record)['days_90_plus'])
                    ->money('NGN')
                    ->toggleable(),

                TextColumn::make('total_outstanding')
                    ->label('Total Outstanding')
                    ->state(fn (Customer $record): float => $resolveAgeing($record)['total'])
                    ->money('NGN')
                    ->weight('bold'),

                TextColumn::make('open_items')
                    ->label('Open Items')
                    ->state(fn (Customer $record): int => $resolveAgeing($record)['count'])
                    ->alignCenter()
                    ->toggleable(),
            ])
            ->defaultSort('customer_name')
            ->headerActions([
                Action::make('customerStatement')
                    ->label('Customer Statement')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('success')
                    ->form([
                        Select::make('customer_id')
                            ->label('Customer')
                            ->options(fn (): array => Customer::query()
                                ->whereHas('creditSales', fn (Builder $query) => $query->where('status', '!=', 'rejected'))
                                ->orderBy('customer_name')
                                ->pluck('customer_name', 'id')
                                ->all())
                            ->searchable()
                            ->required(),
                        DatePicker::make('from')
                            ->label('From')
                            ->default(now()->startOfYear())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        DatePicker::make('to')
                            ->label('To')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        Select::make('format')
                            ->label('Format')
                            ->options(['pdf' => 'PDF', 'xlsx' => 'Excel (XLSX)'])
                            ->default('pdf')
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $customer = Customer::findOrFail($data['customer_id']);
                        $statement = CustomerStatementService::build(
                            $customer,
                            Carbon::parse($data['from']),
                            Carbon::parse($data['to']),
                        );

                        return $data['format'] === 'xlsx'
                            ? CustomerStatementExporter::xlsx($statement)
                            : CustomerStatementExporter::pdf($statement);
                    })
                    ->modalHeading('Customer Statement')
                    ->modalSubmitActionLabel('Download'),

                Action::make('exportAgeing')
                    ->label('Export Ageing')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('info')
                    ->form([
                        DatePicker::make('as_of')
                            ->label('As At')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        Select::make('format')
                            ->label('Format')
                            ->options(['pdf' => 'PDF', 'xlsx' => 'Excel (XLSX)'])
                            ->default('xlsx')
                            ->required(),
                    ])
                    ->action(function (array $data) {
                        $asOf = Carbon::parse($data['as_of']);
                        $rows = DebtorAgeingService::rows($asOf);

                        return $data['format'] === 'pdf'
                            ? CustomerStatementExporter::ageingPdf($rows, $asOf)
                            : CustomerStatementExporter::ageingXlsx($rows, $asOf);
                    })
                    ->modalHeading('Export Debtor Ageing')
                    ->modalSubmitActionLabel('Download'),
            ])
            ->recordActions([
                Action::make('statement')
                    ->label('Statement')
                    ->icon('heroicon-o-document-text')
                    ->color('success')
                    ->form([
                        DatePicker::make('from')
                            ->label('From')
                            ->default(now()->startOfYear())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        DatePicker::make('to')
                            ->label('To')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        Select::make('format')
                            ->label('Format')
                            ->options(['pdf' => 'PDF', 'xlsx' => 'Excel (XLSX)'])
                            ->default('pdf')
                            ->required(),
                    ])
                    ->action(function (Customer $record, array $data) {
                        $statement = CustomerStatementService::build(
                            $record,
                            Carbon::parse($data['from']),
                            Carbon::parse($data['to']),
                        );

                        return $data['format'] === 'xlsx'
                            ? CustomerStatementExporter::xlsx($statement)
                            : CustomerStatementExporter::pdf($statement);
                    })
                    ->modalHeading(fn (Customer $record): string => 'Statement - '.$record->customer_name)
                    ->modalSubmitActionLabel('Download'),
            ])
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No outstanding credit balances')
            ->emptyStateDescription('There are no customers with outstanding credit at the moment.');
    }
}
