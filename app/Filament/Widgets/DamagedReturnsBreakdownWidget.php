<?php

namespace App\Filament\Widgets;

use App\Enums\DamageSource;
use App\Filament\Exports\DamagedStockReturnExporter;
use App\Filament\Traits\HasBreakdownViewAction;
use App\Models\DamagedStockReturn;
use App\Models\ProductType;
use App\Models\Warehouse;
use Filament\Actions\ExportAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Livewire\Attributes\On;

class DamagedReturnsBreakdownWidget extends TableWidget
{
    use HasBreakdownViewAction;

    protected static ?string $heading = 'Damaged Stock Returns Breakdown';

    protected int|string|array $columnSpan = 'full';

    #[On('refresh-dashboard')]
    public function refreshWidget(): void {}

    public static function canView(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'manager', 'supervisor', 'accountant', 'general_manager', 'general_accountant', 'auditor']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => DamagedStockReturn::with(['warehouse', 'productType', 'user', 'approver'])
                ->orderBy('created_at', 'desc'))
            ->columns([
                TextColumn::make('id')
                    ->label('#')
                    ->sortable(),
                TextColumn::make('user.name')
                    ->label('Returned By'),
                TextColumn::make('source')
                    ->label('Source')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => DamageSource::tryFrom((string) $state)?->getLabel() ?? 'Agent Return')
                    ->color(fn (?string $state): string => DamageSource::tryFrom((string) $state)?->color() ?? 'warning'),
                TextColumn::make('warehouse.name')
                    ->label('Warehouse'),
                TextColumn::make('productType.name')
                    ->label('Product'),
                TextColumn::make('grammage')
                    ->label('Weight')
                    ->getStateUsing(fn ($record): string => ProductType::formatGrammage($record->productType, (int) $record->grammage)),
                TextColumn::make('quantity')
                    ->label('Qty')
                    ->sortable(),
                TextColumn::make('reason')
                    ->label('Reason')
                    ->limit(40),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state) => match ($state) {
                        'pending' => 'warning',
                        'approved' => 'success',
                        'rejected' => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('approver.name')
                    ->label('Approved By')
                    ->placeholder('-'),
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'approved' => 'Approved',
                        'rejected' => 'Rejected',
                    ]),
                SelectFilter::make('source')
                    ->label('Source')
                    ->options(collect(DamageSource::cases())
                        ->mapWithKeys(fn (DamageSource $source): array => [$source->value => $source->getLabel()])
                        ->all()),
                SelectFilter::make('warehouse_id')
                    ->label('Warehouse')
                    ->options(fn () => Warehouse::pluck('name', 'id')),
            ])
            ->headerActions([
                ExportAction::make()
                    ->exporter(DamagedStockReturnExporter::class),
            ])
            ->recordActions([
                $this->breakdownViewAction(),
            ])
            ->paginated(15);
    }
}
