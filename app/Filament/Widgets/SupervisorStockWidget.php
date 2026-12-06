<?php

namespace App\Filament\Widgets;

use App\Filament\Exports\AgentStockExporter;
use App\Models\AgentStock;
use App\Models\ProductType;
use App\Models\User;
use App\Support\SalesScope;
use Filament\Actions\ExportAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;

class SupervisorStockWidget extends TableWidget
{
    protected static ?int $sort = 1;

    protected static ?string $heading = 'CSR Stock Levels';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public function table(Table $table): Table
    {
        $agentIds = SalesScope::for(auth()->user())->csrIds();

        return $table
            ->query(
                fn () => AgentStock::whereIn('user_id', $agentIds)
                    ->with('agent')
                    ->orderBy('product_name')
                    ->orderBy('grammage')
            )
            ->columns([
                TextColumn::make('agent.name')
                    ->label('Agent')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('product_name')
                    ->label('Product')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn ($record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage))
                    ->sortable(),

                TextColumn::make('quantity')
                    ->label('Qty')
                    ->sortable()
                    ->color(fn ($state) => $state > 0 ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('agent_id')
                    ->label('Agent')
                    ->options(fn () => User::whereIn('id', SalesScope::for(auth()->user())->csrIds())
                        ->where('role', 'community_sales_representative')
                        ->active()
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $agentId) => $query->where('user_id', $agentId),
                    )),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(AgentStockExporter::class),
            ])
            ->defaultSort('product_name');
    }
}
