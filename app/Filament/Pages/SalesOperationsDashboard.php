<?php

namespace App\Filament\Pages;

use App\Enums\PriceTier;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\SalesRecords\SalesRecordResource;
use App\Filament\Widgets\AgentCreditSalesWidget;
use App\Filament\Widgets\CreditSalesOutstandingStatsWidget;
use App\Filament\Widgets\CsrPendingDispatchesWidget;
use App\Filament\Widgets\CsrSalesRecordsWidget;
use App\Filament\Widgets\CsrStocksWidget;
use App\Filament\Widgets\DistributorDamagedReturnsWidget;
use App\Filament\Widgets\DistributorInventoryWidget;
use App\Filament\Widgets\MerchandiserSalesApprovalWidget;
use App\Filament\Widgets\OrderStatsWidget;
use App\Filament\Widgets\OverdueCreditSalesWidget;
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
use App\Models\Setting;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\PriceResolver;
use App\Services\SalesRecordService;
use App\Support\ProductLinePricing;
use App\Support\ProductTypeOptions;
use App\Support\WarehouseOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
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
            CsrStocksWidget::class,
            AgentCreditSalesWidget::class,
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
            CsrPendingDispatchesWidget::class,
            CsrSalesRecordsWidget::class,
            OverdueCreditSalesWidget::class,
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
        $actions = [
            $this->getRecordMiniWarehouseSaleAction(),
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
        ];

        if (auth()->user()?->isAreaSalesManager() || auth()->user()?->isRegionalManager()) {
            $actions[] = $this->getNewSaleAction();
            $actions[] = $this->getNewCustomerAction();
            $actions[] = $this->getRequestStockAction();
        }

        if (auth()->user()?->isRegionalManager() && AddAgent::canAccess()) {
            $actions[] = Action::make('addAgent')
                ->label('Add Agent')
                ->icon('heroicon-o-user-plus')
                ->button()
                ->url(AddAgent::getUrl());
        }

        if (auth()->user()?->isAreaSalesManager() && Setting::getValue('stock_at_hand_enabled', '0') === '1') {
            $actions[] = $this->getStockCountAction();
        }

        return $actions;
    }

    private function getNewSaleAction(): Action
    {
        return Action::make('newSale')
            ->label('New Sale')
            ->icon('heroicon-o-plus-circle')
            ->color('primary')
            ->url(SalesRecordResource::getUrl('create'));
    }

    private function getNewCustomerAction(): Action
    {
        return Action::make('newCustomer')
            ->label('New Customer')
            ->icon('heroicon-o-user-plus')
            ->color('success')
            ->url(CustomerResource::getUrl('create'));
    }

    private function getRequestStockAction(): Action
    {
        return Action::make('requestStock')
            ->label('Request Stock')
            ->icon('heroicon-o-shopping-cart')
            ->color('warning')
            ->visible(fn (): bool => ! (auth()->user()?->isRegionalManager() ?? false)
                || WarehouseOptions::forRegionalManager(auth()->user()) !== [])
            ->form([
                Select::make('from_warehouse_id')
                    ->label('From Warehouse')
                    ->options(function (): array {
                        $user = auth()->user();

                        if ($user?->isRegionalManager()) {
                            return WarehouseOptions::forRegionalManager($user);
                        }

                        return Warehouse::query()
                            ->where('is_active', true)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->searchable()
                    ->required(),
                Repeater::make('items')
                    ->label('Stock Items')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn (): array => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('grammage', null)),
                        Select::make('grammage')
                            ->label('Weight (g)')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                            ->required()
                            ->live(),
                        TextInput::make('quantity')
                            ->label('Quantity')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->required(),
                    ])
                    ->addActionLabel('Add Item')
                    ->defaultItems(1)
                    ->minItems(1)
                    ->required(),
                Textarea::make('notes')
                    ->label('Request Notes'),
            ])
            ->action(function (array $data): void {
                $user = auth()->user();

                if ($user?->isRegionalManager()) {
                    $allowedWarehouseIds = array_map(
                        'intval',
                        array_keys(WarehouseOptions::forRegionalManager($user)),
                    );

                    if (! in_array((int) $data['from_warehouse_id'], $allowedWarehouseIds, true)) {
                        Notification::make()
                            ->danger()
                            ->title('Warehouse not available')
                            ->body('Select a warehouse assigned to you.')
                            ->send();

                        return;
                    }
                }

                $transfer = StockTransfer::create([
                    'from_warehouse_id' => $data['from_warehouse_id'],
                    'to_agent_id' => auth()->id(),
                    'requested_by' => auth()->id(),
                    'status' => 'requested',
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $item) {
                    $transfer->items()->create($item);
                }

                Notification::make()
                    ->title('Stock request submitted')
                    ->body('Your stock request is awaiting warehouse dispatch.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Request Stock')
            ->modalButton('Submit Request');
    }

    private function getStockCountAction(): Action
    {
        return Action::make('submitStockCount')
            ->label('Submit Stock Count')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('info')
            ->form([
                Toggle::make('is_additional_count')
                    ->label('This is an additional count (adds to existing stock)')
                    ->default(false)
                    ->live(),
                Repeater::make('items')
                    ->label('Physical Stock Count')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn (): array => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn ($set) => $set('grammage', null)),
                        Select::make('grammage')
                            ->label('Weight (g)')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                            ->required()
                            ->live(),
                        TextInput::make('quantity')
                            ->label('Quantity on Hand')
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->required(),
                    ])
                    ->addActionLabel('Add Item')
                    ->defaultItems(1)
                    ->minItems(1)
                    ->required(),
                Textarea::make('notes')
                    ->label('Notes'),
            ])
            ->action(function (array $data): void {
                $stockCount = StockCount::create([
                    'user_id' => auth()->id(),
                    'is_additional_count' => $data['is_additional_count'] ?? false,
                    'status' => 'pending',
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $item) {
                    $productType = ProductType::find($item['product_type_id']);

                    $stockCount->items()->create([
                        'product_type_id' => $item['product_type_id'],
                        'product_name' => $productType?->name ?? 'Unknown Product',
                        'grammage' => $item['grammage'],
                        'quantity' => $item['quantity'],
                    ]);
                }

                Notification::make()
                    ->title('Stock count submitted')
                    ->body('Your physical stock count is pending supervisor approval.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Submit Physical Stock Count')
            ->modalButton('Submit Count');
    }

    private function getRecordMiniWarehouseSaleAction(): Action
    {
        return Action::make('recordMiniWarehouseSale')
            ->label('Record Mini Warehouse Sale')
            ->icon('heroicon-o-shopping-cart')
            ->color('success')
            ->visible(fn (): bool => auth()->user()->warehousesInCharge()->where('type', 'mini')->exists())
            ->form([
                Select::make('warehouse_id')
                    ->label('Mini Warehouse')
                    ->options(fn (): array => auth()->user()->warehousesInCharge()->where('type', 'mini')->where('is_active', true)->pluck('name', 'id')->all())
                    ->required(),
                Select::make('price_tier')
                    ->label('Price Tier')
                    ->options(PriceTier::options())
                    ->default(PriceTier::Retail->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                        $tier = PriceTier::resolve($state);

                        foreach ($get('items') ?? [] as $key => $item) {
                            if (! is_array($item)) {
                                continue;
                            }

                            $productType = ProductType::find($item['product_type_id'] ?? null);
                            $grammage = (int) ($item['grammage'] ?? 0);

                            if (! $productType || $grammage <= 0) {
                                continue;
                            }

                            $price = PriceResolver::unitPrice($productType, $grammage, null, $tier);

                            if ($price !== null) {
                                $set("items.{$key}.price", $price);
                            }
                        }
                    }),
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
                                $tier = PriceTier::resolve($get('../../price_tier'));
                                $set('price', $productType ? PriceResolver::unitPrice($productType, (int) $get('grammage'), null, $tier) : null);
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
                $tier = PriceTier::resolve($data['price_tier'] ?? null);

                $products = collect($data['items'])->map(function (array $item) use ($tier): array {
                    $productType = ProductType::find($item['product_type_id']);

                    return [
                        'product_name' => $productType?->name ?? 'Unknown',
                        'grammage' => (int) $item['grammage'],
                        'quantity' => (int) $item['quantity'],
                        'price' => (float) $item['price'],
                        'carton_price' => $productType ? PriceResolver::cartonPrice($productType, (int) $item['grammage'], null, $tier) : null,
                        'price_tier' => $tier->value,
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
