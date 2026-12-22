<?php

namespace App\Filament\Pages;

use App\Enums\PriceTier;
use App\Filament\Pages\Concerns\HasDashboardBreakdownModals;
use App\Filament\Pages\Concerns\HasDashboardDateFilter;
use App\Filament\Widgets\AgentCreditSalesWidget;
use App\Filament\Widgets\CsrAssignedOrdersWidget;
use App\Filament\Widgets\CsrDailySalesWidget;
use App\Filament\Widgets\CsrPendingDispatchesWidget;
use App\Filament\Widgets\CsrSalesRecordsWidget;
use App\Filament\Widgets\CsrStatsWidget;
use App\Filament\Widgets\CsrStocksWidget;
use App\Filament\Widgets\DamagedStockReturnFormWidget;
use App\Filament\Widgets\OrderStatsWidget;
use App\Filament\Widgets\OverdueCreditSalesWidget;
use App\Filament\Widgets\WarehouseReturnFormWidget;
use App\Models\AgentStock;
use App\Models\Customer;
use App\Models\Inventory;
use App\Models\ProductType;
use App\Models\Setting;
use App\Models\State;
use App\Models\StockCount;
use App\Models\StockTransfer;
use App\Models\User;
use App\Rules\ElevenDigitPhoneNumber;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\CsrOrderService;
use App\Services\PriceResolver;
use App\Support\ProductLinePricing;
use App\Support\ProductTypeOptions;
use App\Support\WarehouseOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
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

class CsrDashboard extends BaseDashboard
{
    use HasDashboardBreakdownModals;
    use HasDashboardDateFilter;

    protected static string $routePath = '/csr-dashboard';

    protected static ?string $slug = 'csr-dashboard';

    protected static ?string $navigationLabel = 'Dashboard';

    protected static ?int $navigationSort = -1;

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('community_sales_representative');
    }

    public static function canViewNavigation(): bool
    {
        return auth()->check() && auth()->user()->hasRole('community_sales_representative');
    }

    public function getHeaderWidgets(): array
    {
        return [
            CsrDailySalesWidget::class,
            CsrStatsWidget::class,
            OrderStatsWidget::class,
            AgentCreditSalesWidget::class,
            CsrStocksWidget::class,
        ];
    }

    public function getWidgets(): array
    {
        return [
            CsrAssignedOrdersWidget::class,
            CsrPendingDispatchesWidget::class,
            CsrSalesRecordsWidget::class,
            OverdueCreditSalesWidget::class,
            DamagedStockReturnFormWidget::class,
            WarehouseReturnFormWidget::class,
        ];
    }

    protected function getHeaderActions(): array
    {
        $actions = [];

        $actions[] = $this->getDateFilterAction();
        $actions[] = $this->getClearDateFilterAction();
        $actions[] = $this->getCreditBreakdownAction();
        $actions[] = $this->getOrderBreakdownAction();

        $actions[] = Action::make('newSalesRecord')
            ->label('New Sales Record')
            ->icon('heroicon-o-plus-circle')
            ->color('primary')
            ->url(route('filament.admin.resources.sales-records.create'));

        $actions[] = Action::make('newCustomer')
            ->label('New Customer')
            ->icon('heroicon-o-user-plus')
            ->color('success')
            ->url(route('filament.admin.resources.customers.create'));

        $actions[] = $this->getNewOrderAction();

        $actions[] = $this->getRequestStockAction();

        if (Setting::getValue('stock_at_hand_enabled', '0') === '1') {
            $actions[] = $this->getStockCountAction();
        }

        return $actions;
    }

    private function getNewOrderAction(): Action
    {
        return Action::make('newOrder')
            ->label('New Order')
            ->icon('heroicon-o-shopping-bag')
            ->color('primary')
            ->modalWidth('7xl')
            ->form([
                Select::make('customer_id')
                    ->label('Customer')
                    ->options(fn (): array => Customer::query()
                        ->orderBy('customer_name')
                        ->pluck('customer_name', 'id')
                        ->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set, ?string $state): void {
                        if (! $state) {
                            return;
                        }

                        $customer = Customer::find($state);
                        $set('customer_name', $customer?->customer_name);
                        $set('customer_phone', $customer?->phone_number);
                        $set('customer_state_id', null);
                    }),

                TextInput::make('customer_name')
                    ->label('New Customer Name')
                    ->visible(fn (Get $get): bool => blank($get('customer_id')))
                    ->required(fn (Get $get): bool => blank($get('customer_id')))
                    ->maxLength(255),

                TextInput::make('customer_phone')
                    ->label('New Customer Phone')
                    ->tel()
                    ->visible(fn (Get $get): bool => blank($get('customer_id')))
                    ->maxLength(11)
                    ->rule(new ElevenDigitPhoneNumber),

                Select::make('customer_state_id')
                    ->label('New Customer State')
                    ->options(fn (): array => State::pluck('name', 'id')->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => blank($get('customer_id')))
                    ->required(fn (Get $get): bool => blank($get('customer_id')))
                    ->exists('states', 'id'),

                Textarea::make('delivery_details')
                    ->label('Delivery Address / Details')
                    ->rows(2)
                    ->columnSpanFull(),

                DatePicker::make('expected_delivery_date')
                    ->label('Expected Delivery Date')
                    ->native(false)
                    ->minDate(now()->toDateString())
                    ->displayFormat('d/m/Y'),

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

                        self::recalculateOrderTotal($set, $get);
                    })
                    ->columnSpanFull(),

                Repeater::make('items')
                    ->label('Order Items')
                    ->schema([
                        Select::make('product_type_id')
                            ->label('Product')
                            ->options(fn (): array => ProductTypeOptions::forAgents())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $set('grammage', null);
                                $set('price', null);
                                $set('cartons', 0);
                                $set('pieces', 0);
                                $set('carton_quantity', 1);
                                $set('quantity', 0);
                                $set('line_total', 0);
                                self::recalculateOrderTotal($set, $get);
                            }),

                        Select::make('grammage')
                            ->label('Weight')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_type_id')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_type_id'))])
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $productType = ProductType::find($get('product_type_id'));
                                $tier = PriceTier::resolve($get('../../price_tier'));
                                $price = $productType
                                    ? PriceResolver::unitPrice($productType, (int) ($get('grammage') ?? 0), null, $tier)
                                    : null;

                                if ($price !== null) {
                                    $set('price', $price);
                                }

                                self::recalculateOrderQuantity($set, $get);
                            }),

                        TextInput::make('cartons')
                            ->label('Cartons')
                            ->numeric()
                            ->integer()
                            ->default(0)
                            ->minValue(0)
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateOrderQuantity($set, $get)),

                        TextInput::make('pieces')
                            ->label('Units')
                            ->numeric()
                            ->integer()
                            ->default(1)
                            ->minValue(0)
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateOrderQuantity($set, $get)),

                        TextInput::make('quantity')
                            ->label('Total Pieces')
                            ->numeric()
                            ->integer()
                            ->readOnly()
                            ->default(1)
                            ->minValue(1)
                            ->helperText(fn (Get $get): ?string => $this->csrOrderStockHint($get)),

                        Hidden::make('carton_quantity')
                            ->default(1),

                        TextInput::make('price')
                            ->label('Unit Price (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->readOnly()
                            ->required()
                            ->helperText('Price from the selected price tier.'),

                        TextInput::make('line_total')
                            ->label('Line Total (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->readOnly()
                            ->dehydrated(false)
                            ->default(0),
                    ])
                    ->columns(7)
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateOrderTotal($set, $get))
                    ->deleteAction(fn ($action) => $action->after(fn (Set $set, Get $get) => self::recalculateOrderTotal($set, $get)))
                    ->addActionLabel('Add Item')
                    ->defaultItems(1)
                    ->minItems(1)
                    ->required(),

                TextInput::make('total_price')
                    ->label('Order Total (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->readOnly()
                    ->dehydrated(false)
                    ->default(0),

                Radio::make('stock_source')
                    ->label('Stock Source')
                    ->options([
                        'held' => 'Stock at hand',
                        'warehouse' => 'Request from warehouse',
                    ])
                    ->default('held')
                    ->required()
                    ->live(),

                Select::make('warehouse_id')
                    ->label('Fulfilling Warehouse')
                    ->options(fn (): array => WarehouseOptions::forAgent(auth()->user()))
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('stock_source') === 'warehouse')
                    ->required(fn (Get $get): bool => $get('stock_source') === 'warehouse'),

                Select::make('preferred_payment_option')
                    ->label('Payment Option')
                    ->options([
                        'bank_transfer' => 'Bank Transfer',
                        'cash_on_delivery' => 'Cash on Delivery',
                        'pos' => 'POS',
                        'mobile_money' => 'Mobile Money',
                        'cheque' => 'Cheque',
                    ])
                    ->nullable(),

                FileUpload::make('payment_proof_path')
                    ->label('Payment Proof')
                    ->helperText('Upload the payment receipt. Finance will verify it before this order is released for delivery.')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/payment-proofs')
                    ->visibility('private')
                    ->imageEditor()
                    ->required()
                    ->columnSpanFull(),
            ])
            ->action(function (array $data): void {
                $tier = PriceTier::resolve($data['price_tier'] ?? null);

                $items = collect($data['items'] ?? [])->map(fn (array $item): array => [
                    'product_type_id' => (int) ($item['product_type_id'] ?? 0),
                    'grammage' => (int) ($item['grammage'] ?? 0),
                    'cartons' => (int) ($item['cartons'] ?? 0),
                    'pieces' => (int) ($item['pieces'] ?? 0),
                    'price' => (float) ($item['price'] ?? 0),
                    'price_tier' => $tier->value,
                ])->all();

                try {
                    $order = CsrOrderService::create([
                        'price_tier' => $tier->value,
                        'customer_id' => $data['customer_id'] ?? null,
                        'customer_name' => $data['customer_name'] ?? null,
                        'customer_phone' => $data['customer_phone'] ?? null,
                        'customer_state_id' => $data['customer_state_id'] ?? null,
                        'delivery_details' => $data['delivery_details'] ?? null,
                        'expected_delivery_date' => $data['expected_delivery_date'] ?? null,
                        'items' => $items,
                        'stock_source' => $data['stock_source'] ?? 'held',
                        'warehouse_id' => $data['warehouse_id'] ?? null,
                        'preferred_payment_option' => $data['preferred_payment_option'] ?? null,
                        'payment_proof_path' => $data['payment_proof_path'] ?? null,
                    ], auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Order could not be submitted')
                        ->body(collect($exception->errors())->flatten()->implode(' '))
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Order submitted')
                    ->body("Order #{$order->id} has been submitted and is awaiting finance payment verification.")
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Place CSR Order')
            ->modalButton('Submit Order');
    }

    private function csrOrderStockHint(Get $get): ?string
    {
        $productTypeId = (int) ($get('product_type_id') ?? 0);
        $grammage = (int) ($get('grammage') ?? 0);

        if ($productTypeId <= 0 || $grammage <= 0) {
            return null;
        }

        $stockSource = $get('../../stock_source') ?? 'held';

        if ($stockSource === 'warehouse') {
            $warehouseId = (int) ($get('../../warehouse_id') ?? 0);

            if ($warehouseId <= 0) {
                return 'Select a warehouse to see available stock.';
            }

            $available = Inventory::query()
                ->where('warehouse_id', $warehouseId)
                ->where('product_type_id', $productTypeId)
                ->where('grammage', $grammage)
                ->sum('quantity');

            return "Available in warehouse: {$available} pieces.";
        }

        $available = AgentStock::query()
            ->where('user_id', auth()->id())
            ->where('product_type_id', $productTypeId)
            ->where('grammage', $grammage)
            ->sum('quantity');

        return "Available at hand: {$available} pieces.";
    }

    private static function recalculateOrderQuantity(Set $set, Get $get): void
    {
        $productType = ProductType::find($get('product_type_id'));
        $cartonQuantity = $productType?->cartonQuantityFor((int) ($get('grammage') ?? 0)) ?? 1;

        $set('carton_quantity', $cartonQuantity);
        $set('quantity', ProductLinePricing::quantityFromCartons(
            (int) ($get('cartons') ?? 0),
            (int) ($get('pieces') ?? 0),
            $cartonQuantity,
        ));
        self::recalculateOrderLineTotal($set, $get);
    }

    private static function recalculateOrderLineTotal(Set $set, Get $get): void
    {
        $productType = ProductType::find($get('product_type_id'));
        $lineTotal = ProductLinePricing::lineTotal([
            'product_name' => $productType?->name,
            'grammage' => (int) ($get('grammage') ?? 0),
            'quantity' => (int) ($get('quantity') ?? 0),
            'cartons' => (int) ($get('cartons') ?? 0),
            'pieces' => (int) ($get('pieces') ?? 0),
            'carton_quantity' => (int) ($get('carton_quantity') ?? 0),
            'price' => (float) ($get('price') ?? 0),
            'carton_price' => null,
            'price_tier' => PriceTier::resolve($get('../../price_tier'))->value,
        ], $productType);

        $set('line_total', $lineTotal);
        self::recalculateOrderTotal($set, $get);
    }

    private static function recalculateOrderTotal(Set $set, Get $get): void
    {
        $items = $get('../../items');
        $isItemContext = is_array($items);

        if (! $isItemContext) {
            $items = $get('items') ?? [];
        }

        $total = ProductLinePricing::total(is_array($items) ? $items : []);

        if ($isItemContext) {
            $set('../../total_price', $total);
        } else {
            $set('total_price', $total);
        }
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
                $userId = auth()->id();

                $stockCount = StockCount::create([
                    'user_id' => $userId,
                    'is_additional_count' => $data['is_additional_count'] ?? false,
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
                    ->body('Your physical stock count is pending supervisor approval.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Submit Physical Stock Count')
            ->modalButton('Submit Count');
    }

    private function getRequestStockAction(): Action
    {
        return Action::make('requestStock')
            ->label('Request Stock')
            ->icon('heroicon-o-shopping-cart')
            ->color('warning')
            ->form([
                Select::make('source_type')
                    ->label('Source Type')
                    ->options([
                        'warehouse' => 'From Warehouse',
                        'csr_peer' => 'From CSR Peer',
                    ])
                    ->default('warehouse')
                    ->required()
                    ->live(),

                Select::make('from_warehouse_id')
                    ->label('From Warehouse')
                    ->options(fn () => $this->getWarehouseOptions())
                    ->searchable()
                    ->required()
                    ->visible(fn (callable $get) => $get('source_type') === 'warehouse')
                    ->live(),

                Select::make('peer_scope')
                    ->label('Request From')
                    ->options([
                        'lga' => 'Same LGA',
                        'state' => 'Same State',
                        'country' => 'Country Wide',
                    ])
                    ->default('lga')
                    ->required()
                    ->visible(fn (callable $get) => $get('source_type') === 'csr_peer')
                    ->live(),

                Select::make('from_agent_id')
                    ->label('Select CSR')
                    ->options(fn (callable $get) => $this->getCsrPeerOptions($get('peer_scope')))
                    ->searchable()
                    ->required()
                    ->visible(fn (callable $get) => $get('source_type') === 'csr_peer')
                    ->live(),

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
                if ($data['source_type'] === 'warehouse') {
                    $transfer = StockTransfer::create([
                        'from_warehouse_id' => $data['from_warehouse_id'],
                        'to_agent_id' => auth()->id(),
                        'requested_by' => auth()->id(),
                        'status' => 'requested',
                        'notes' => $data['notes'] ?? null,
                    ]);
                } else {
                    $transfer = StockTransfer::create([
                        'from_agent_id' => $data['from_agent_id'],
                        'to_agent_id' => auth()->id(),
                        'requested_by' => auth()->id(),
                        'status' => 'requested',
                        'notes' => $data['notes'] ?? null,
                    ]);
                }

                foreach ($data['items'] as $item) {
                    $transfer->items()->create($item);
                }

                Notification::make()
                    ->title('Stock request submitted successfully')
                    ->body('Your request has been sent for approval.')
                    ->success()
                    ->send();

                $this->dispatch('refresh-dashboard');
            })
            ->modalHeading('Request Stock')
            ->modalButton('Submit Request');
    }

    private function getWarehouseOptions(): array
    {
        return WarehouseOptions::forAgent(auth()->user());
    }

    private function getCsrPeerOptions(string $scope = 'lga'): array
    {
        $user = auth()->user();

        $query = User::where('role', 'community_sales_representative')
            ->where('id', '!=', $user->id);

        match ($scope) {
            'lga' => $query->where('lga_id', $user->lga_id),
            'state' => $query->where('state_id', $user->state_id),
            'country' => null,
            default => null,
        };

        return $query->pluck('name', 'id')->toArray();
    }
}
