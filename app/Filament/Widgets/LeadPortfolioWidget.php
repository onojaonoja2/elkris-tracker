<?php

namespace App\Filament\Widgets;

use App\Filament\Exports\PortfolioCustomerExporter;
use App\Models\Customer;
use App\Models\User;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class LeadPortfolioWidget extends TableWidget
{
    protected static ?string $heading = 'Team Portfolio';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()->hasRole('lead');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(function (): Builder {
                $leadId = auth()->id();
                $repIds = User::where('lead_id', $leadId)->where('role', 'rep')->pluck('id')->toArray();

                return Customer::query()
                    ->where(function ($query) use ($leadId, $repIds) {
                        $query->whereHas('leads', fn ($q) => $q->where('users.id', $leadId))
                            ->orWhereHas('reps', fn ($q) => $q->whereIn('users.id', $repIds))
                            ->orWhere('lead_id', $leadId)
                            ->orWhereHas('agent', fn ($query) => $query
                                ->where('role', 'community_sales_representative')
                                ->where(function ($query) use ($leadId, $repIds): void {
                                    $query->where('lead_id', $leadId)
                                        ->orWhere('portfolio_agent_id', $leadId);

                                    if ($repIds !== []) {
                                        $query->orWhereIn('portfolio_agent_id', $repIds);
                                    }
                                }));
                    });
            })
            ->columns([
                TextColumn::make('customer_name')
                    ->label('Customer Name')
                    ->searchable(),
                TextColumn::make('agent.name')
                    ->label('Created By / CSR')
                    ->searchable(),
                TextColumn::make('phone_number')
                    ->label('Phone')
                    ->searchable(),
                TextColumn::make('rep.name')
                    ->label('Assigned Rep')
                    ->searchable(),
                TextColumn::make('address')
                    ->label('Address')
                    ->searchable()
                    ->limit(30),
                TextColumn::make('total_purchases')
                    ->label('Purchases')
                    ->getStateUsing(fn ($record): int => $record->orders()->where('status', 'delivered')->where('is_migrated_order', false)->count())
                    ->sortable()
                    ->color(fn ($state): string => $state > 0 ? 'success' : 'danger'),
                TextColumn::make('created_at')
                    ->label('Date Added')
                    ->date('d/m/Y'),
                TextColumn::make('conversion_status')
                    ->label('Conversion')
                    ->badge()
                    ->getStateUsing(fn (Customer $record): string => $record->orders()->where('is_migrated_order', false)->exists() ? 'Converted' : 'Pending')
                    ->color(fn (string $state): string => $state === 'Converted' ? 'success' : 'warning'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Filter::make('segment')
                    ->label('Segment')
                    ->form([
                        Select::make('segment')
                            ->label('Segment')
                            ->options([
                                'all' => 'All Customers',
                                'most_purchases' => 'Most Purchases',
                                'not_called_3d' => 'Not Called in 3 Days',
                                'not_called_7d' => 'Not Called in 7 Days',
                                'not_called_15d' => 'Not Called in 15 Days',
                                'not_called_20d' => 'Not Called in 20 Days',
                                'not_called_30d' => 'Not Called in 30 Days',
                                'never_called' => 'Never Called',
                                'no_purchases' => 'No Purchases',
                                'new_call_3d' => 'New - Call in 3 Days',
                            ])
                            ->default('all')
                            ->selectablePlaceholder(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (($data['segment'] ?? null) && $data['segment'] !== 'all') {
                            self::applySegmentFilter($query, $data['segment']);
                        }

                        return $query;
                    }),
                Filter::make('created_at')
                    ->form([
                        DatePicker::make('created_from')
                            ->label('From Date')
                            ->closeOnDateSelection(),
                        DatePicker::make('created_until')
                            ->label('To Date')
                            ->closeOnDateSelection(),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['created_from'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
                            ->when($data['created_until'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date));
                    }),
                Filter::make('rep_filter')
                    ->label('Filter by Rep')
                    ->form([
                        Select::make('rep_id')
                            ->label('Select Rep')
                            ->options(fn () => User::where('lead_id', auth()->id())->where('role', 'rep')->pluck('name', 'id'))
                            ->searchable()
                            ->placeholder('All Reps'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query->when($data['rep_id'], fn (Builder $query, $repId) => $query
                            ->where(function (Builder $query) use ($repId): void {
                                $query->where('rep_id', $repId)
                                    ->orWhereHas('agent', fn (Builder $query) => $query
                                        ->where('role', 'community_sales_representative')
                                        ->where('portfolio_agent_id', $repId));
                            }));
                    }),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(PortfolioCustomerExporter::class),
            ])
            ->paginated([10, 25, 50]);
    }

    public static function applySegmentFilter(Builder $query, string $segment): void
    {
        match ($segment) {
            'most_purchases' => $query
                ->withCount(['orders as orders_count' => fn ($q) => $q->where('status', 'delivered')])
                ->orderByDesc('orders_count'),
            'not_called_3d' => $query->whereDoesntHave('callLogs', fn ($q) => $q->where('called_at', '>=', now()->subDays(3))),
            'not_called_7d' => $query->whereDoesntHave('callLogs', fn ($q) => $q->where('called_at', '>=', now()->subDays(7))),
            'not_called_15d' => $query->whereDoesntHave('callLogs', fn ($q) => $q->where('called_at', '>=', now()->subDays(15))),
            'not_called_20d' => $query->whereDoesntHave('callLogs', fn ($q) => $q->where('called_at', '>=', now()->subDays(20))),
            'not_called_30d' => $query->whereDoesntHave('callLogs', fn ($q) => $q->where('called_at', '>=', now()->subDays(30))),
            'never_called' => $query->whereDoesntHave('callLogs'),
            'no_purchases' => $query->whereDoesntHave('orders', fn ($q) => $q->where('status', 'delivered')),
            'new_call_3d' => $query->whereHas('reps', function ($q) {
                $q->where('users.id', auth()->id())
                    ->where('customer_rep.created_at', '>=', now()->subDays(3));
            })->whereDoesntHave('callLogs', function ($q) {
                $q->where('called_at', '>=', now()->subDays(3));
            }),
            default => null,
        };
    }
}
