<?php

namespace App\Filament\Pages;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Widgets\CreditSalesOutstandingStatsWidget;
use App\Filament\Widgets\DistributorDamagedReturnsWidget;
use App\Filament\Widgets\DistributorInventoryWidget;
use App\Filament\Widgets\MerchandiserSalesApprovalWidget;
use App\Filament\Widgets\OrderStatsWidget;
use App\Filament\Widgets\SupervisorCreditSalesWidget;
use App\Filament\Widgets\SupervisorCsrListWidget;
use App\Filament\Widgets\SupervisorDamagedReturnsWidget;
use App\Filament\Widgets\SupervisorDispatchStockWidget;
use App\Filament\Widgets\SupervisorMerchandiserListWidget;
use App\Filament\Widgets\SupervisorSalesByGeoWidget;
use App\Filament\Widgets\SupervisorSalesRecordsWidget;
use App\Filament\Widgets\SupervisorStatsWidget;
use App\Filament\Widgets\SupervisorStockCountApprovalWidget;
use App\Filament\Widgets\SupervisorStockCountFinalApprovalWidget;
use App\Filament\Widgets\SupervisorStockTransferApprovalWidget;
use App\Filament\Widgets\SupervisorStockWidget;
use App\Filament\Widgets\WarehouseDirectSalesWidget;
use App\Filament\Widgets\WarehouseDispatchRequestsWidget;
use App\Filament\Widgets\WarehouseIncomingDispatchesWidget;
use App\Filament\Widgets\WarehouseOutgoingDispatchesWidget;
use App\Filament\Widgets\WarehouseRecentMovementsWidget;
use App\Filament\Widgets\WarehouseStocksWidget;
use App\Models\ProductType;
use App\Services\PriceResolver;
use App\Services\SalesRecordService;
use App\Support\ProductLinePricing;
use App\Support\ProductTypeOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\ValidationException;

class SalesOperationsDashboard extends BaseDashboard
{
    use HasDashboardDateFilter;
    use HasRoleBasedNavigationGroup;

    protected static array $navigationRoles = ['regional_manager', 'area_sales_manager'];

    protected static string $routePath = '/sales-operations-dashboard';

    protected static ?string $slug = 'sales-operations-dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -1;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(['regional_manager', 'area_sales_manager']);
    }

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->hasAnyRole(['regional_manager', 'area_sales_manager']);
    }

    public function getHeaderWidgets(): array
    {
        return [
            SupervisorStatsWidget::class,
            CreditSalesOutstandingStatsWidget::class,
            OrderStatsWidget::class,
            DistributorInventoryWidget::class,
        ];
    }

    public function getWidgets(): array
    {
        return [
            SupervisorCsrListWidget::class,
            SupervisorMerchandiserListWidget::class,
            MerchandiserSalesApprovalWidget::class,
            DistributorDamagedReturnsWidget::class,
            SupervisorStockWidget::class,
            SupervisorStockTransferApprovalWidget::class,
            SupervisorStockCountApprovalWidget::class,
            SupervisorStockCountFinalApprovalWidget::class,
            SupervisorSalesByGeoWidget::class,
            SupervisorSalesRecordsWidget::class,
            SupervisorCreditSalesWidget::class,
            SupervisorDamagedReturnsWidget::class,
            SupervisorDispatchStockWidget::class,
            WarehouseStocksWidget::class,
            WarehouseDispatchRequestsWidget::class,
            WarehouseIncomingDispatchesWidget::class,
            WarehouseOutgoingDispatchesWidget::class,
            WarehouseDirectSalesWidget::class,
            WarehouseRecentMovementsWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getRecordMiniWarehouseSaleAction(),
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
        ];
    }

    private function getRecordMiniWarehouseSaleAction(): Action
    {
        return Action::make('recordMiniWarehouseSale')
            ->label('Record Mini Warehouse Sale')
            ->icon('heroicon-o-shopping-cart')
            ->color('success')
            ->visible(fn (): bool => auth()->user()->managedWarehouses()->where('type', 'mini')->exists())
            ->form([
                Select::make('warehouse_id')
                    ->label('Mini Warehouse')
                    ->options(fn (): array => auth()->user()->managedWarehouses()->where('type', 'mini')->where('is_active', true)->pluck('name', 'id')->all())
                    ->required(),
                Repeater::make('items')
                    ->label('Products Sold')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn (): array => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => $set('grammage', null)),
                        Select::make('grammage')
                            ->label('Weight')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $productType = ProductType::find($get('product_type_id'));
                                $set('price', $productType ? PriceResolver::unitPrice($productType, (int) $get('grammage')) : null);
                            }),
                        TextInput::make('quantity')
                            ->label('Quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                        TextInput::make('price')
                            ->label('Unit Price')
                            ->numeric()
                            ->prefix('₦')
                            ->required(),
                    ])
                    ->defaultItems(1)
                    ->minItems(1)
                    ->required(),
                TextInput::make('customer_name')
                    ->label('Customer Name (optional)'),
                TextInput::make('customer_phone')
                    ->label('Customer Phone (optional)')
                    ->tel()
                    ->maxLength(11),
                FileUpload::make('receipt_path')
                    ->label('Receipt / Payment Proof (optional)')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/sales-records')
                    ->visibility('private')
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $products = collect($data['items'])->map(function (array $item): array {
                    $productType = ProductType::find($item['product_type_id']);

                    return [
                        'product_name' => $productType?->name ?? 'Unknown',
                        'grammage' => (int) $item['grammage'],
                        'quantity' => (int) $item['quantity'],
                        'price' => (float) $item['price'],
                        'carton_price' => $productType ? PriceResolver::cartonPrice($productType, (int) $item['grammage']) : null,
                    ];
                })->all();

                try {
                    SalesRecordService::submitWarehouseDirectSale([
                        'warehouse_id' => $data['warehouse_id'],
                        'products' => $products,
                        'total_value' => ProductLinePricing::total($products),
                        'receipt_path' => $data['receipt_path'] ?? null,
                        'customer_name' => $data['customer_name'] ?? null,
                        'customer_phone' => $data['customer_phone'] ?? null,
                    ], auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Sale failed')
                        ->body($e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Mini warehouse sale recorded')
                    ->body('Stock has been deducted and the sale is awaiting accounting review.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Record Mini Warehouse Sale')
            ->modalButton('Record Sale');
    }
}
