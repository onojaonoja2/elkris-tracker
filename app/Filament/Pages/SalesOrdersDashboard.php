<?php

namespace App\Filament\Pages;

use App\Enums\AssignmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PriceTier;
use App\Filament\Pages\Concerns\HasDashboardBreakdownModals;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Widgets\OfficeSalesStatsWidget;
use App\Filament\Widgets\OrderStatsWidget;
use App\Filament\Widgets\SalesAssignedOrdersWidget;
use App\Filament\Widgets\SalesCsrOverviewWidget;
use App\Filament\Widgets\SalesDamagedReturnWidget;
use App\Filament\Widgets\SalesInventoryStatsWidget;
use App\Filament\Widgets\SalesPendingOrdersWidget;
use App\Filament\Widgets\SalesStockRequestWidget;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\State;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Rules\ElevenDigitPhoneNumber;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\OrderAssignmentService;
use App\Services\OrderPricingService;
use App\Services\PriceResolver;
use App\Services\SalesRecordService;
use App\Services\StockTransferService;
use App\Support\ProductLinePricing;
use App\Support\ProductPriceForm;
use App\Support\ProductTypeOptions;
use App\Support\WarehouseOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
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

class SalesOrdersDashboard extends BaseDashboard
{
    use HasDashboardBreakdownModals;
    use HasDashboardDateFilter;

    protected static string $routePath = '/sales-orders-dashboard';

    protected static ?string $slug = 'sales-orders-dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -1;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('sales');
    }

    public static function canViewNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('sales');
    }

    public static function getNavigationLabel(): string
    {
        return 'Dashboard';
    }

    public function mount()
    {
        if (! auth()->check() || ! auth()->user()->hasRole('sales')) {
            return redirect()->to(Dashboard::getUrl([], isAbsolute: false, panel: 'admin'));
        }
    }

    public function getHeaderWidgets(): array
    {
        return [
            OfficeSalesStatsWidget::class,
            SalesInventoryStatsWidget::class,
            OrderStatsWidget::class,
        ];
    }

    public function getWidgets(): array
    {
        return [
            SalesStockRequestWidget::class,
            SalesPendingOrdersWidget::class,
            SalesAssignedOrdersWidget::class,
            SalesCsrOverviewWidget::class,
            SalesDamagedReturnWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->getDateFilterAction(),
            $this->getClearDateFilterAction(),
            $this->getAllOrderBreakdownAction(),
            $this->getOfficeSalesBreakdownAction(),
            $this->buildRequestStockAction(),
            $this->buildRecordOfficeSaleAction(),
            $this->buildInitiateOrderAction(),
            $this->buildSubmitStockCountAction(),
        ];
    }

    private function buildRequestStockAction(): Action
    {
        return Action::make('requestStock')
            ->label('Request Stock')
            ->icon('heroicon-o-shopping-cart')
            ->color('warning')
            ->form([
                Select::make('from_warehouse_id')
                    ->label('From Warehouse')
                    ->options(fn () => Warehouse::pluck('name', 'id'))
                    ->searchable()
                    ->required(),
                Repeater::make('items')
                    ->label('Stock Items')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn () => ProductTypeOptions::forAgents())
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
            ->action(function (array $data) {
                $transfer = StockTransfer::create([
                    'from_warehouse_id' => $data['from_warehouse_id'],
                    'to_agent_id' => auth()->id(),
                    'requested_by' => auth()->id(),
                    'status' => 'requested',
                    'requires_approval' => true,
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $item) {
                    $transfer->items()->create($item);
                }

                Notification::make()
                    ->title('Stock request submitted')
                    ->body('Your request is pending accountant approval.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Request Stock from Warehouse')
            ->modalButton('Submit Request');
    }

    private function buildRecordOfficeSaleAction(): Action
    {
        return Action::make('recordOfficeSale')
            ->label('Record Office Sale')
            ->icon('heroicon-o-currency-dollar')
            ->color('success')
            ->form([
                Select::make('price_tier')
                    ->label('Price Tier')
                    ->options(PriceTier::options())
                    ->default(PriceTier::Retail->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get) => ProductPriceForm::applyPricesForProductType($set, $get)),
                Select::make('product_type_id')
                    ->label('Product')
                    ->options(fn () => ProductTypeOptions::forAgents())
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('grammage', null);
                        $set('cartons', 0);
                        $set('pieces', 0);
                        $set('carton_price', null);
                        $set('carton_quantity', 1);
                        $set('quantity', 0);
                    }),
                Select::make('grammage')
                    ->label('Weight')
                    ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                    ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get): void {
                        ProductPriceForm::applyPricesForProductType($set, $get);
                        self::recalculateActionQuantity($set, $get);
                    }),
                TextInput::make('cartons')
                    ->label('Cartons')
                    ->numeric()
                    ->integer()
                    ->default(0)
                    ->minValue(0)
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateActionQuantity($set, $get)),
                TextInput::make('pieces')
                    ->label('Units')
                    ->numeric()
                    ->integer()
                    ->default(1)
                    ->minValue(0)
                    ->rules(fn (Get $get): array => ((int) $get('cartons') + (int) $get('pieces')) < 1 && (int) ($get('quantity') ?? 0) < 1 ? ['min:1'] : [])
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateActionQuantity($set, $get)),
                TextInput::make('quantity')
                    ->label('Total Pieces')
                    ->numeric()
                    ->integer()
                    ->readOnly()
                    ->default(1)
                    ->minValue(1),
                Hidden::make('carton_quantity')
                    ->default(1),
                Radio::make('stock_source')
                    ->label('Stock Source')
                    ->options([
                        'held' => 'Stock at hand',
                        'warehouse' => 'From warehouse',
                    ])
                    ->default('held')
                    ->required()
                    ->live(),
                Select::make('warehouse_id')
                    ->label('Warehouse')
                    ->options(fn () => WarehouseOptions::forSales(auth()->user()))
                    ->searchable()
                    ->helperText(fn () => WarehouseOptions::hasAssignedWarehouses(auth()->user())
                        ? null
                        : 'No warehouse is assigned to you yet, showing all active warehouses.')
                    ->visible(fn (callable $get) => $get('stock_source') === 'warehouse')
                    ->required(fn (callable $get) => $get('stock_source') === 'warehouse'),
                TextInput::make('price')
                    ->label('Unit Price (₦)')
                    ->numeric()
                    ->nullable()
                    ->required(fn (Get $get): bool => blank($get('carton_price')) || (float) $get('carton_price') <= 0)
                    ->minValue(0.01)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, Get $get) => ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get))
                    ->helperText('Auto-filled from the selected price tier or derived from carton price ÷ units.'),
                TextInput::make('carton_price')
                    ->label('Carton Price (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->minValue(0)
                    ->nullable()
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Set $set, Get $get) => ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get))
                    ->disabled(fn (): bool => ! (auth()->user()?->canSetTransactionCartonPrice() ?? false))
                    ->helperText(function (Get $get): string {
                        $tier = PriceTier::resolve($get('price_tier'));
                        $default = PriceResolver::cartonPrice(
                            (int) ($get('product_type_id') ?? 0),
                            (int) ($get('grammage') ?? 0),
                            null,
                            $tier,
                        );

                        return $default === null
                            ? 'Optional. If blank, the unit price applies to every piece.'
                            : 'Tier default: ₦'.number_format($default, 2).'. Leave blank to use it.';
                    }),
                TextInput::make('customer_name')
                    ->label('Customer Name (optional)'),
                TextInput::make('customer_phone')
                    ->label('Customer Phone (optional)')
                    ->tel()
                    ->maxLength(11)
                    ->rule(new ElevenDigitPhoneNumber),
                FileUpload::make('receipt_path')
                    ->label('Receipt / Payment Proof (optional)')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/sales-records')
                    ->visibility('private')
                    ->imageEditor()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data) {
                $user = auth()->user();
                $pt = ProductType::find($data['product_type_id']);
                $stockSource = $data['stock_source'] ?? 'held';
                $tier = PriceTier::resolve($data['price_tier'] ?? null);
                $cartonQuantity = (int) ($data['carton_quantity'] ?? 0);
                $cartonQuantity = $cartonQuantity > 0 ? $cartonQuantity : ($pt?->cartonQuantityFor((int) $data['grammage']) ?? 1);
                $providedCartonPrice = filled($data['carton_price'] ?? null)
                    ? (float) $data['carton_price']
                    : null;
                $cartonPrice = $providedCartonPrice
                    ?? ($pt ? PriceResolver::cartonPrice($pt, (int) $data['grammage'], null, $tier) : null);
                $unitPrice = (float) ($data['price'] ?? 0);
                if ($unitPrice <= 0) {
                    $unitPrice = ProductLinePricing::resolveUnitPrice(null, $providedCartonPrice, $cartonQuantity)
                        ?? (float) (PriceResolver::unitPrice($pt, (int) $data['grammage'], null, $tier) ?? 0);
                }
                $productLine = [
                    'product_name' => $pt?->name,
                    'grammage' => $data['grammage'],
                    'quantity' => (int) $data['quantity'],
                    'cartons' => (int) ($data['cartons'] ?? 0),
                    'pieces' => (int) ($data['pieces'] ?? 0),
                    'carton_quantity' => $cartonQuantity,
                    'price' => $unitPrice,
                    'carton_price' => $cartonPrice,
                    'price_tier' => $tier->value,
                ];
                $lineTotal = ProductLinePricing::lineTotal($productLine, $pt);

                try {
                    SalesRecordService::submitSale([
                        'agent_type' => 'sales',
                        'stock_source' => $stockSource,
                        'warehouse_id' => $stockSource === 'warehouse' ? ($data['warehouse_id'] ?? null) : null,
                        'products' => [$productLine],
                        'total_value' => $lineTotal,
                        'receipt_path' => $data['receipt_path'] ?? null,
                        'vendor_name' => $data['customer_name'] ?? null,
                        'customer_name' => $data['customer_name'] ?? null,
                        'customer_phone' => $data['customer_phone'] ?? null,
                    ], $user->id);
                } catch (ValidationException $e) {
                    Notification::make()
                        ->title('Insufficient stock')
                        ->body($e->getMessage())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make()
                    ->title('Office sale submitted')
                    ->body($stockSource === 'warehouse'
                        ? "Sale of {$data['quantity']}x {$pt?->name} (".ProductType::formatGrammage($pt, (int) $data['grammage']).') submitted. Stock will be dispatched from the warehouse and is pending accountant approval.'
                        : "Sale of {$data['quantity']}x {$pt?->name} (".ProductType::formatGrammage($pt, (int) $data['grammage']).') submitted for accountant approval.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Record Office Sale')
            ->modalButton('Record Sale');
    }

    private function buildInitiateOrderAction(): Action
    {
        return Action::make('initiateOrder')
            ->label('Initiate Order')
            ->icon('heroicon-o-document-plus')
            ->color('primary')
            ->form([
                Select::make('customer_id')
                    ->label('Customer')
                    ->options(fn () => Customer::pluck('customer_name', 'id'))
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('new_customer_name', null);
                        $set('new_customer_phone', null);
                        $set('new_customer_state_id', null);
                    }),
                TextInput::make('new_customer_name')
                    ->label('Or create new customer name')
                    ->hidden(fn (callable $get) => filled($get('customer_id')))
                    ->required(fn (callable $get) => ! filled($get('customer_id'))),
                TextInput::make('new_customer_phone')
                    ->label('New Customer Phone')
                    ->tel()
                    ->maxLength(11)
                    ->rule(new ElevenDigitPhoneNumber)
                    ->hidden(fn (callable $get) => filled($get('customer_id')))
                    ->required(fn (callable $get) => ! filled($get('customer_id'))),
                Select::make('new_customer_state_id')
                    ->label('New Customer State')
                    ->options(fn (): array => State::pluck('name', 'id')->all())
                    ->searchable()
                    ->hidden(fn (callable $get) => filled($get('customer_id')))
                    ->required(fn (callable $get) => ! filled($get('customer_id')))
                    ->exists('states', 'id'),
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

                            $set("items.{$key}.carton_price", PriceResolver::cartonPrice($productType, $grammage, null, $tier));
                        }
                    }),
                Repeater::make('items')
                    ->label('Order Items')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn () => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('grammage', null);
                                $set('cartons', 0);
                                $set('pieces', 0);
                                $set('carton_price', null);
                                $set('carton_quantity', 1);
                                $set('quantity', 0);
                            }),
                        Select::make('grammage')
                            ->label('Weight (g)')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                ProductPriceForm::applyPricesForProductType($set, $get, 'product_type_id', 'grammage', 'price', 'carton_price', $get('../../price_tier'));
                                self::recalculateActionQuantity($set, $get);
                            }),
                        TextInput::make('cartons')
                            ->label('Cartons')
                            ->numeric()
                            ->integer()
                            ->default(0)
                            ->minValue(0)
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateActionQuantity($set, $get)),
                        TextInput::make('pieces')
                            ->label('Units')
                            ->numeric()
                            ->integer()
                            ->default(1)
                            ->minValue(0)
                            ->rules(fn (Get $get): array => ((int) $get('cartons') + (int) $get('pieces')) < 1 && (int) ($get('quantity') ?? 0) < 1 ? ['min:1'] : [])
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateActionQuantity($set, $get)),
                        TextInput::make('quantity')
                            ->label('Total Pieces')
                            ->numeric()
                            ->integer()
                            ->readOnly()
                            ->default(1)
                            ->minValue(1),
                        Hidden::make('carton_quantity')
                            ->default(1),
                        TextInput::make('price')
                            ->label('Unit Price (₦)')
                            ->numeric()
                            ->nullable()
                            ->required(fn (Get $get): bool => blank($get('carton_price')) || (float) $get('carton_price') <= 0)
                            ->minValue(0.01)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get) => ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get))
                            ->helperText('Auto-filled from the selected price tier or derived from carton price ÷ units.'),
                        TextInput::make('carton_price')
                            ->label('Carton Price (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->minValue(0)
                            ->nullable()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get) => ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get))
                            ->disabled(fn (): bool => ! (auth()->user()?->canSetTransactionCartonPrice() ?? false))
                            ->helperText(function (Get $get): string {
                                $tier = PriceTier::resolve($get('../../price_tier'));
                                $default = PriceResolver::cartonPrice(
                                    (int) ($get('product_type_id') ?? 0),
                                    (int) ($get('grammage') ?? 0),
                                    null,
                                    $tier,
                                );

                                return $default === null
                                    ? 'Optional. If blank, the unit price applies to every piece.'
                                    : 'Tier default: ₦'.number_format($default, 2).'. Leave blank to use it.';
                            }),
                    ])
                    ->addActionLabel('Add Item')
                    ->defaultItems(1)
                    ->minItems(1)
                    ->required(),
                Radio::make('stock_source')
                    ->label('Stock Source')
                    ->options([
                        'held' => 'Stock at hand',
                        'warehouse' => 'From warehouse',
                    ])
                    ->default('held')
                    ->required()
                    ->live(),
                Select::make('warehouse_id')
                    ->label('Warehouse')
                    ->options(fn () => WarehouseOptions::forSales(auth()->user()))
                    ->searchable()
                    ->helperText(fn () => WarehouseOptions::hasAssignedWarehouses(auth()->user())
                        ? null
                        : 'No warehouse is assigned to you yet, showing all active warehouses.')
                    ->visible(fn (callable $get) => $get('stock_source') === 'warehouse')
                    ->required(fn (callable $get) => $get('stock_source') === 'warehouse'),
                Textarea::make('notes')
                    ->label('Order Notes'),
            ])
            ->action(function (array $data) {
                $user = auth()->user();
                $stockSource = $data['stock_source'] ?? 'held';

                $customerId = $data['customer_id'];
                if (! $customerId && filled($data['new_customer_name'] ?? null)) {
                    $customer = Customer::create([
                        'agent_id' => $user->id,
                        'customer_name' => $data['new_customer_name'],
                        'phone_number' => $data['new_customer_phone'] ?? null,
                        'state_id' => $data['new_customer_state_id'] ?? null,
                    ]);
                    $customerId = $customer->id;
                }

                $tier = PriceTier::resolve($data['price_tier'] ?? null);

                $lines = collect($data['items'])->map(function (array $item) use ($tier): array {
                    $pt = ProductType::find($item['product_type_id']);
                    $cartonQuantity = (int) ($item['carton_quantity'] ?? 0);
                    $cartonQuantity = $cartonQuantity > 0 ? $cartonQuantity : ($pt?->cartonQuantityFor((int) $item['grammage']) ?? 1);
                    $providedCartonPrice = filled($item['carton_price'] ?? null)
                        ? (float) $item['carton_price']
                        : null;
                    $cartonPrice = $providedCartonPrice
                        ?? ($pt ? PriceResolver::cartonPrice($pt, (int) $item['grammage'], null, $tier) : null);
                    $unitPrice = (float) ($item['price'] ?? 0);
                    if ($unitPrice <= 0) {
                        $unitPrice = ProductLinePricing::resolveUnitPrice(null, $providedCartonPrice, $cartonQuantity)
                            ?? (float) (PriceResolver::unitPrice($pt, (int) $item['grammage'], null, $tier) ?? 0);
                    }

                    return [
                        'product_type_id' => $item['product_type_id'],
                        'product_name' => $pt?->name ?? 'Unknown',
                        'grammage' => $item['grammage'],
                        'quantity' => (int) $item['quantity'],
                        'cartons' => (int) ($item['cartons'] ?? 0),
                        'pieces' => (int) ($item['pieces'] ?? 0),
                        'carton_quantity' => $cartonQuantity,
                        'price' => $unitPrice,
                        'carton_price' => $cartonPrice,
                        'price_tier' => $tier->value,
                    ];
                })->all();

                $warehouseId = $stockSource === 'warehouse' ? ($data['warehouse_id'] ?? null) : null;

                if ($warehouseId) {
                    try {
                        StockTransferService::assertWarehouseStockAvailable($warehouseId, $lines);
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Insufficient warehouse stock')
                            ->body($e->getMessage())
                            ->danger()
                            ->send();

                        return;
                    }
                }

                $totalPrice = ProductLinePricing::total($lines);

                $order = Order::create([
                    'customer_id' => $customerId,
                    'user_id' => $user->id,
                    'status' => OrderStatus::Pending,
                    'total_price' => $totalPrice,
                    'assignment_status' => AssignmentStatus::None,
                    'stock_source' => $stockSource,
                    'warehouse_id' => $warehouseId,
                ]);

                foreach ($lines as $line) {
                    $order->products()->create([
                        'product_type_id' => $line['product_type_id'],
                        'product_name' => $line['product_name'],
                        'grammage' => $line['grammage'],
                        'quantity' => $line['quantity'],
                        'cartons' => $line['cartons'],
                        'pieces' => $line['pieces'],
                        'carton_quantity' => $line['carton_quantity'],
                        'price' => $line['price'],
                        'carton_price' => $line['carton_price'],
                        'price_tier' => $line['price_tier'],
                    ]);
                }

                OrderPricingService::recalculate($order);

                if ($warehouseId) {
                    OrderAssignmentService::routeOrderToWarehouse($order, $warehouseId, $user->id, $user->id);
                }

                Notification::make()
                    ->title('Order initiated')
                    ->body($warehouseId
                        ? "Order #{$order->id} created successfully. Stock will be dispatched from the warehouse."
                        : "Order #{$order->id} created successfully.")
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Initiate New Order')
            ->modalButton('Create Order');
    }

    private static function recalculateActionQuantity(Set $set, Get $get): void
    {
        $productType = ProductType::find($get('product_type_id'));
        $cartonQuantity = $productType?->cartonQuantityFor((int) ($get('grammage') ?? 0)) ?? 1;

        $set('carton_quantity', $cartonQuantity);
        $set('quantity', ProductLinePricing::quantityFromCartons(
            (int) ($get('cartons') ?? 0),
            (int) ($get('pieces') ?? 0),
            $cartonQuantity,
        ));
        ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get);
    }

    private function buildSubmitStockCountAction(): Action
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
                            ->options(fn () => ProductTypeOptions::forAgents())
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
            ->action(function (array $data) {
                $isAdditional = $data['is_additional_count'] ?? false;

                $stockCount = StockCount::create([
                    'user_id' => auth()->id(),
                    'is_additional_count' => $isAdditional,
                    'status' => 'pending',
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($data['items'] as $item) {
                    $pt = ProductType::find($item['product_type_id']);
                    $stockCount->items()->create([
                        'product_type_id' => $item['product_type_id'],
                        'product_name' => $pt?->name ?? 'Unknown Product',
                        'grammage' => $item['grammage'],
                        'quantity' => $item['quantity'],
                    ]);
                }

                Notification::make()
                    ->title('Stock count submitted')
                    ->body('Your physical stock count is pending accountant approval.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Submit Physical Stock Count')
            ->modalButton('Submit Count');
    }
}
