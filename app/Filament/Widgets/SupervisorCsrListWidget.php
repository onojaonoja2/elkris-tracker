<?php

namespace App\Filament\Widgets;

use App\Filament\Helpers\StockDestinationFields;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Traits\HasBreakdownViewAction;
use App\Filament\Traits\HasCsrOverview;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\StockTransfer;
use App\Models\User;
use App\Notifications\AccountStatusNotification;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\CsrAsmAssignmentService;
use App\Services\StockTransferService;
use App\Support\ProductTypeOptions;
use App\Support\SalesScope;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;

class SupervisorCsrListWidget extends TableWidget
{
    use HasBreakdownViewAction;
    use HasCsrOverview {
        HasCsrOverview::userBreakdown insteadof HasBreakdownViewAction;
    }

    protected static ?int $sort = 3;

    protected static ?string $heading = 'CSR Overview';

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.supervisor-csr-list-widget';

    public string $statusTab = 'active';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function setStatusTab(string $tab): void
    {
        if (! in_array($tab, ['active', 'suspended'], true)) {
            return;
        }

        $this->statusTab = $tab;
        $this->resetTable();
    }

    public function table(Table $table): Table
    {
        $stats = $this->csrStats();
        $isActive = $this->statusTab !== 'suspended';

        return $table
            ->query(
                fn () => SalesScope::for(auth()->user())
                    ->applyToUsers(
                        User::where('role', 'community_sales_representative')
                            ->where('is_active', $isActive)
                    )
                    ->with(['state', 'lga', 'lead', 'portfolioAgent', 'areaSalesManager'])
                    ->orderBy('name')
            )
            ->columns([
                ...$this->csrOverviewColumns($stats),
                TextColumn::make('areaSalesManager.name')
                    ->label('Area Sales Manager')
                    ->placeholder('Unassigned')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('lead.name')
                    ->label('Team Lead')
                    ->placeholder('Unassigned')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('portfolioAgent.name')
                    ->label('Assigned Rep')
                    ->placeholder('Unassigned')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('assigned_cities')
                    ->label('Assigned Cities')
                    ->getStateUsing(fn (User $record): string => implode(', ', $record->assigned_cities ?? []) ?: '-')
                    ->toggleable(),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
                Action::make('viewProfile')
                    ->label('View Profile')
                    ->icon('heroicon-o-identification')
                    ->color('gray')
                    ->size('sm')
                    ->url(fn (User $record): string => UserResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn (User $record): bool => UserResource::canEditRecord($record)),
                Action::make('assignCsr')
                    ->label('Assign Team Lead / Rep')
                    ->icon('heroicon-o-user-group')
                    ->color('info')
                    ->size('sm')
                    ->form(fn (User $record): array => [
                        Select::make('lead_id')
                            ->label('Team Lead')
                            ->options(function () use ($record): array {
                                $options = User::activeLeadOptions();

                                if ($record->lead && ! isset($options[$record->lead_id])) {
                                    $options = [$record->lead_id => $record->lead->name] + $options;
                                }

                                return $options;
                            })
                            ->searchable()
                            ->placeholder('Unassigned')
                            ->default($record->lead_id),
                        Select::make('portfolio_agent_id')
                            ->label('Assigned Rep')
                            ->options(function () use ($record): array {
                                $options = User::activeRepOptions();

                                if ($record->portfolioAgent && ! isset($options[$record->portfolio_agent_id])) {
                                    $options = [$record->portfolio_agent_id => $record->portfolioAgent->name] + $options;
                                }

                                return $options;
                            })
                            ->searchable()
                            ->placeholder('Unassigned')
                            ->default($record->portfolio_agent_id),
                    ])
                    ->action(function (User $record, array $data): void {
                        $record->update([
                            'lead_id' => $data['lead_id'] ?? null,
                            'portfolio_agent_id' => $data['portfolio_agent_id'] ?? null,
                        ]);

                        Notification::make()
                            ->title('CSR assignment updated')
                            ->body("{$record->name}'s Team Lead and Rep assignments have been updated.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('assignAsm')
                    ->label('Assign ASM')
                    ->icon('heroicon-o-user-circle')
                    ->color('primary')
                    ->size('sm')
                    ->visible(fn (): bool => (auth()->user()?->isNationalSupervisor() ?? false)
                        || (auth()->user()?->isStateSupervisor() ?? false))
                    ->form(function (User $record): array {
                        $options = CsrAsmAssignmentService::asmOptionsForCsr($record, auth()->user());
                        $currentId = $record->area_sales_manager_id ? (int) $record->area_sales_manager_id : null;

                        return [
                            Select::make('area_sales_manager_id')
                                ->label('Area Sales Manager')
                                ->options($options)
                                ->searchable()
                                ->required()
                                ->default($currentId !== null && array_key_exists($currentId, $options) ? $currentId : null),
                        ];
                    })
                    ->action(function (User $record, array $data): void {
                        try {
                            CsrAsmAssignmentService::assignBySupervisor(
                                $record,
                                (int) $data['area_sales_manager_id'],
                                auth()->user(),
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('ASM assignment failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        $asmName = $record->fresh('areaSalesManager')->areaSalesManager?->name;

                        Notification::make()
                            ->title('ASM assignment updated')
                            ->body("{$record->name} now reports to ".($asmName ?? 'the selected ASM').'.')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    })
                    ->modalHeading('Assign Area Sales Manager'),

                Action::make('collectStock')
                    ->label('Collect Stock')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('warning')
                    ->size('sm')
                    ->visible(fn (User $record): bool => $record->is_active && ($stats['stock']->get($record->id, 0) ?? 0) > 0)
                    ->form(fn (User $record): array => [
                        ...StockDestinationFields::make($record),
                        Repeater::make('items')
                            ->label('Stock to Collect')
                            ->schema([
                                Select::make('product_type_id')
                                    ->label('Product')
                                    ->options(fn () => ProductTypeOptions::forAgents())
                                    ->searchable()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(fn ($set) => $set('grammage', null)),

                                Select::make('grammage')
                                    ->label('Weight')
                                    ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                                    ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                                    ->required()
                                    ->live(),
                            ])
                            ->defaultItems(1)
                            ->minItems(1)
                            ->addActionLabel('Add Item'),
                        Textarea::make('notes')
                            ->label('Collection Notes'),
                    ])
                    ->action(function (User $record, array $data) {
                        $agentStocks = AgentStock::where('user_id', $record->id)->get();

                        $items = collect($data['items'])
                            ->filter(fn ($item) => ! empty($item['product_type_id']) && ! empty($item['grammage']))
                            ->map(function (array $item) use ($agentStocks): array {
                                $matchingStocks = $agentStocks
                                    ->where('product_type_id', (int) $item['product_type_id'])
                                    ->where('grammage', (int) $item['grammage']);

                                return [
                                    'product_type_id' => (int) $item['product_type_id'],
                                    'product_name' => $matchingStocks->first()?->product_name
                                        ?? ProductType::find($item['product_type_id'])?->name
                                        ?? 'Unknown',
                                    'grammage' => (int) $item['grammage'],
                                    'quantity' => (int) $matchingStocks->sum('quantity'),
                                ];
                            })
                            ->values()
                            ->all();

                        if (StockTransferService::collectToDestination($record, $items, $data, $data['notes'] ?? null) === null) {
                            Notification::make()
                                ->title('No stock to collect')
                                ->warning()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('Stock collected')
                            ->body("Stock collected from {$record->name} and transferred to ".StockDestinationFields::label($data).'.')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('collectAllStock')
                    ->label('Collect All')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('warning')
                    ->size('sm')
                    ->visible(fn (User $record): bool => $record->is_active && ($stats['stock']->get($record->id, 0) ?? 0) > 0)
                    ->form(fn (User $record): array => StockDestinationFields::make($record))
                    ->requiresConfirmation()
                    ->modalHeading('Collect All Stock')
                    ->modalDescription(fn (User $record): string => "Collect ALL stock from {$record->name} and transfer it to the selected destination?")
                    ->action(function (User $record, array $data) {
                        $agentStocks = AgentStock::where('user_id', $record->id)->where('quantity', '>', 0)->get();

                        if (StockTransferService::collectToDestination(
                            $record,
                            $this->agentStockItems($agentStocks),
                            $data,
                            'Full stock collection from CSR',
                        ) === null) {
                            Notification::make()
                                ->title('No stock to collect')
                                ->warning()
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->title('All stock collected')
                            ->body("All stock collected from {$record->name} and transferred to ".StockDestinationFields::label($data).'.')
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('suspend')
                    ->label('Suspend')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->size('sm')
                    ->visible(fn (User $record): bool => $record->is_active)
                    ->form(function (User $record): array {
                        $fields = [
                            Textarea::make('reason')
                                ->label('Reason')
                                ->required(),
                        ];

                        if (AgentStock::where('user_id', $record->id)->where('quantity', '>', 0)->exists()) {
                            return [...$fields, ...StockDestinationFields::make($record)];
                        }

                        return $fields;
                    })
                    ->requiresConfirmation()
                    ->modalHeading('Suspend CSR')
                    ->modalDescription(fn (User $record): string => "Suspend {$record->name}? Any stock they hold will be collected and must be transferred to a warehouse or agent.")
                    ->modalButton('Suspend & Collect Stock')
                    ->action(function (User $record, array $data) {
                        $manager = auth()->user();

                        $transfer = DB::transaction(function () use ($record, $data): ?StockTransfer {
                            $agentStocks = AgentStock::where('user_id', $record->id)
                                ->where('quantity', '>', 0)
                                ->lockForUpdate()
                                ->get();

                            $transfer = StockTransferService::collectToDestination(
                                $record,
                                $this->agentStockItems($agentStocks),
                                $data,
                                "Auto-collected on suspension: {$data['reason']}",
                            );

                            $record->suspend($data['reason']);

                            return $transfer;
                        });

                        $record->notify(new AccountStatusNotification(
                            action: 'suspended',
                            managerName: $manager->name,
                            reason: $data['reason'],
                        ));

                        Notification::make()
                            ->title('CSR Suspended')
                            ->body("{$record->name}'s account has been suspended."
                                .($transfer ? ' Their stock was transferred to '.StockDestinationFields::label($data).'.' : ''))
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),

                Action::make('reactivate')
                    ->label('Reactivate')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->size('sm')
                    ->visible(fn (User $record): bool => ! $record->is_active)
                    ->requiresConfirmation()
                    ->modalHeading('Reactivate CSR')
                    ->modalDescription(fn (User $record): string => "Reactivate {$record->name}?")
                    ->action(function (User $record) {
                        $manager = auth()->user();
                        $record->reactivate();

                        $record->notify(new AccountStatusNotification(
                            action: 'reactivated',
                            managerName: $manager->name,
                        ));

                        Notification::make()
                            ->title('CSR Reactivated')
                            ->body("{$record->name}'s account has been reactivated.")
                            ->success()
                            ->send();

                        $this->dispatch('refresh-dashboard');
                    }),
            ])
            ->defaultSort('name')
            ->headerActions([
                Action::make('export')
                    ->label('Export')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->action(function () {
                        return $this->exportXlsx();
                    }),
            ])
            ->paginated([10, 25, 50, -1]);
    }

    /**
     * @param  Collection<int, AgentStock>  $stocks
     * @return array<int, array{product_type_id: int, product_name: string, grammage: int, quantity: int}>
     */
    private function agentStockItems(Collection $stocks): array
    {
        return $stocks->map(fn (AgentStock $stock): array => [
            'product_type_id' => (int) $stock->product_type_id,
            'product_name' => $stock->product_name,
            'grammage' => (int) $stock->grammage,
            'quantity' => (int) $stock->quantity,
        ])->values()->all();
    }
}
