<?php

namespace App\Filament\Pages;

use App\Enums\DamageSource;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Widgets\WarehouseDamagedStockTable;
use App\Models\DamagedInventory;
use App\Services\WarehouseDamageService;
use App\Support\DashboardDateScope;
use App\Support\ProductTypeOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Validation\ValidationException;

class WarehouseDamagedStock extends BasePage
{
    use HasDashboardDateFilter;

    protected static string $navigationRole = 'warehouse_manager';

    protected static ?string $slug = 'warehouse-damaged-stock';

    protected static ?string $navigationLabel = 'Damaged Stock';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBoxXMark;

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.warehouse-damaged-stock';

    public static function canAccess(): bool
    {
        return auth()->check() && (auth()->user()?->canManageWarehouses() ?? false);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && (auth()->user()?->canManageWarehouses() ?? false);
    }

    public static function canViewNavigation(): bool
    {
        return auth()->check() && (auth()->user()?->canManageWarehouses() ?? false);
    }

    public function getWidgets(): array
    {
        return [
            WarehouseDamagedStockTable::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
            Action::make('recordDamage')
                ->label('Record Damage')
                ->icon('heroicon-o-exclamation-triangle')
                ->color('danger')
                ->visible(fn (): bool => auth()->user()?->canManageWarehouses() ?? false)
                ->modalHeading('Record Warehouse Damage')
                ->modalDescription('Deduct damaged stock from this warehouse and move it into damaged stock inventory.')
                ->modalButton('Record Damage')
                ->form([
                    Select::make('warehouse_id')
                        ->label('Warehouse')
                        ->options(fn (): array => auth()->user()
                            ->managedWarehouses()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->default(fn (): ?int => auth()->user()
                            ->managedWarehouses()
                            ->where('is_active', true)
                            ->orderBy('id')
                            ->value('id'))
                        ->searchable()
                        ->required(),
                    Repeater::make('items')
                        ->label('Damaged Items')
                        ->schema([
                            Select::make('product_type_id')
                                ->label('Product')
                                ->options(fn (): array => ProductTypeOptions::forWarehouses())
                                ->searchable()
                                ->required()
                                ->live()
                                ->afterStateUpdated(fn ($set) => $set('grammage', null)),
                            Select::make('grammage')
                                ->label('Weight')
                                ->options(fn (Get $get): array => ProductTypeOptions::grammagesForWarehouses($get('product_type_id')))
                                ->required(),
                            TextInput::make('quantity')
                                ->label('Quantity')
                                ->numeric()
                                ->integer()
                                ->minValue(1)
                                ->required(),
                            Textarea::make('reason')
                                ->label('Reason')
                                ->rows(2),
                        ])
                        ->columns(4)
                        ->addActionLabel('Add Item')
                        ->defaultItems(1)
                        ->minItems(1)
                        ->required()
                        ->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    try {
                        WarehouseDamageService::record($data, auth()->id());
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->danger()
                            ->title('Damage not recorded')
                            ->body(collect($e->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    Notification::make()
                        ->success()
                        ->title('Damage recorded')
                        ->body('Warehouse stock was deducted and moved to damaged stock inventory.')
                        ->send();

                    $this->dispatch('refresh-dashboard');
                }),
            Action::make('exportReport')
                ->label('Export')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('success')
                ->action(fn () => $this->exportReport()),
        ];
    }

    protected function exportReport()
    {
        [$from, $to] = DashboardDateScope::fromSession();

        $warehouseIds = auth()->user()->managedWarehouses()->pluck('id');

        $records = DamagedInventory::where(function ($query) use ($warehouseIds) {
            $query->whereIn('warehouse_id', $warehouseIds)
                ->orWhereIn('destination_warehouse_id', $warehouseIds);
        })
            ->with(['warehouse', 'destinationWarehouse', 'productType', 'damagedStockReturn'])
            ->whereBetween('created_at', [$from, $to])
            ->orderBy('created_at', 'asc')
            ->get();

        $filename = 'damaged_stock_'.date('Y_m_d_H_i_s').'.csv';

        return response()->streamDownload(function () use ($records) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, ['Date', 'Warehouse', 'Source', 'Product', 'Weight (g)', 'Quantity', 'Status', 'Source Return', 'Destination', 'Received At', 'Destroyed At', 'Destroy Reason']);

            foreach ($records as $record) {
                fputcsv($handle, [
                    $record->created_at->format('d/m/Y H:i'),
                    $record->warehouse?->name ?? '-',
                    DamageSource::tryFrom((string) $record->damagedStockReturn?->source)?->getLabel() ?? 'Agent Return',
                    $record->productType?->name ?? '-',
                    $record->grammage,
                    $record->quantity,
                    $record->status,
                    $record->damagedStockReturn?->id ?? '-',
                    $record->destinationWarehouse?->name ?? '-',
                    $record->received_at?->format('d/m/Y H:i') ?? '-',
                    $record->destroyed_at?->format('d/m/Y H:i') ?? '-',
                    $record->destroy_reason ?? '-',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }
}
