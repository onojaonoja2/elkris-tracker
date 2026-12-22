<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\OrderStatus;
use App\Enums\PriceTier;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\OrderAssignmentService;
use App\Services\OrderDeletionService;
use App\Services\PriceResolver;
use App\Support\ProductLinePricing;
use App\Support\ProductPriceForm;
use App\Support\ProductTypeOptions;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\ValidationException;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $recordTitleAttribute = 'id';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Toggle::make('is_migrated_order')
                    ->label('Pre-existing Order (Migration)')
                    ->helperText('Check if this order was placed before the migration. Lifetime purchases will be updated immediately.')
                    ->visible(fn (): bool => Setting::getValue('migrated_orders_enabled', '0') === '1')
                    ->live()
                    ->default(false),

                Select::make('preferred_payment_option')
                    ->label('Preferred Payment Option')
                    ->options([
                        'bank_transfer' => 'Bank Transfer',
                        'cash_on_delivery' => 'Cash on Delivery',
                        'pos' => 'POS',
                        'mobile_money' => 'Mobile Money',
                        'cheque' => 'Cheque',
                    ]),

                TextInput::make('total_price')
                    ->label('Total Price (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->readOnly()
                    ->default(0),

                DatePicker::make('expected_delivery_date')
                    ->label('Expected Delivery Date')
                    ->native(false)
                    ->displayFormat('d/m/Y'),

                Select::make('status')
                    ->options([
                        'pending' => 'Pending',
                        'dispatched' => 'Dispatched',
                        'delivered' => 'Delivered',
                        'cancelled' => 'Cancelled',
                    ])
                    ->default('pending')
                    ->required()
                    ->live()
                    ->rules([
                        fn (Get $get, ?Order $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record) {
                            $status = $value instanceof BackedEnum ? $value->value : $value;

                            if ($status !== OrderStatus::Delivered->value) {
                                return;
                            }

                            if ($record && ($record->status === OrderStatus::Delivered || $record->is_migrated_order)) {
                                return;
                            }

                            if (! $record?->hasPaymentProof()) {
                                $fail('A payment proof must be uploaded before this order can be marked as delivered.');

                                return;
                            }

                            $handlerId = $get('delivered_by_sales');

                            if (blank($record?->assigned_to) && blank($handlerId)) {
                                $fail('Select the sales personnel who handled the delivery.');

                                return;
                            }

                            $processor = $record->assignedTo ?? ($handlerId ? User::find($handlerId) : null);

                            if ($processor && ! OrderAssignmentService::hasSufficientStock($processor, $record)) {
                                $fail("{$processor->name} does not hold enough stock to deliver this order.");
                            }
                        },
                    ])
                    ->hidden(fn (Get $get): bool => (bool) $get('is_migrated_order')),

                Select::make('delivered_by_sales')
                    ->label('Delivered By (Sales Personnel)')
                    ->helperText('Select the sales personnel who handled the delivery.')
                    ->options(fn () => User::where('role', 'sales')->active()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->visible(fn (Get $get, ?Order $record): bool => self::isDeliveredSelected($get('status')) && blank($record?->assigned_to) && ! ($record?->is_migrated_order ?? false))
                    ->required(fn (Get $get, ?Order $record): bool => self::isDeliveredSelected($get('status')) && blank($record?->assigned_to) && ! ($record?->is_migrated_order ?? false)),

                Textarea::make('delivery_details')
                    ->columnSpanFull(),

                Select::make('price_tier')
                    ->label('Price Tier')
                    ->options(PriceTier::options())
                    ->default(fn (?Order $record): string => PriceTier::resolve($record?->products()->value('price_tier'))->value)
                    ->selectablePlaceholder(false)
                    ->dehydrated(false)
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                        $tier = PriceTier::resolve($state);

                        foreach ($get('products') ?? [] as $key => $line) {
                            if (! is_array($line)) {
                                continue;
                            }

                            $productType = ProductType::where('name', $line['product_name'] ?? null)->first();
                            $grammage = (int) ($line['grammage'] ?? 0);

                            $set("products.{$key}.price_tier", $tier->value);

                            if (! $productType || $grammage <= 0) {
                                continue;
                            }

                            $price = PriceResolver::unitPrice($productType, $grammage, null, $tier);

                            if ($price !== null) {
                                $set("products.{$key}.price", $price);
                            }

                            $set("products.{$key}.carton_price", PriceResolver::cartonPrice($productType, $grammage, null, $tier));
                        }

                        self::recalculateTotalPrice($set, $get);
                    }),

                Repeater::make('products')
                    ->relationship()
                    ->mutateRelationshipDataBeforeFillUsing(function (array $data): array {
                        $productType = isset($data['product_type_id'])
                            ? ProductType::find($data['product_type_id'])
                            : ProductType::where('name', $data['product_name'] ?? null)->first();

                        $grammage = (int) ($data['grammage'] ?? 0);
                        $cartonQuantity = (int) ($data['carton_quantity'] ?? 0);
                        $cartonQuantity = $cartonQuantity > 0
                            ? $cartonQuantity
                            : ($productType?->cartonQuantityFor($grammage) ?? 1);

                        if (($data['cartons'] ?? null) === null && ($data['pieces'] ?? null) === null && (int) ($data['quantity'] ?? 0) > 0) {
                            $data['cartons'] = intdiv((int) $data['quantity'], $cartonQuantity);
                            $data['pieces'] = (int) $data['quantity'] % $cartonQuantity;
                        }

                        $data['carton_quantity'] = $cartonQuantity;
                        $data['price_tier'] = PriceTier::resolve($data['price_tier'] ?? null)->value;
                        $data['line_total'] = ProductLinePricing::lineTotal($data);

                        return $data;
                    })
                    ->mutateRelationshipDataBeforeSaveUsing(function (array $data): array {
                        $productType = ProductType::where('name', $data['product_name'] ?? null)->first();
                        $cartonQuantity = $productType?->cartonQuantityFor((int) ($data['grammage'] ?? 0)) ?? 1;
                        $cartons = (int) ($data['cartons'] ?? 0);
                        $pieces = (int) ($data['pieces'] ?? 0);
                        $tier = PriceTier::resolve($data['price_tier'] ?? null);

                        $data['carton_quantity'] = $cartonQuantity;
                        $data['price_tier'] = $tier->value;

                        if (blank($data['carton_price'] ?? null)) {
                            $data['carton_price'] = $productType
                                ? PriceResolver::cartonPrice($productType, (int) ($data['grammage'] ?? 0), null, $tier)
                                : null;
                        }

                        $resolvedCartonPrice = $data['carton_price'] !== null ? (float) $data['carton_price'] : null;
                        $unitPrice = (float) ($data['price'] ?? 0);

                        if ($unitPrice <= 0) {
                            $unitPrice = ProductLinePricing::resolveUnitPrice(null, $resolvedCartonPrice, $cartonQuantity) ?? 0;
                        }

                        if ($unitPrice > 0) {
                            $data['price'] = round($unitPrice, 2);
                        }

                        if (($cartons + $pieces) > 0) {
                            $data['quantity'] = ProductLinePricing::quantityFromCartons($cartons, $pieces, $cartonQuantity);
                        }

                        return $data;
                    })
                    ->schema([
                        Select::make('product_name')
                            ->label('Product')
                            ->options(fn () => ProductTypeOptions::forAgentsByName())
                            ->searchable()
                            ->required()
                            ->live()
                            ->columnSpan(4)
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $set('grammage', null);
                                $set('price', null);
                                $set('cartons', 0);
                                $set('pieces', 0);
                                $set('carton_price', null);
                                $set('carton_quantity', 1);
                                $set('quantity', 0);
                                $set('line_total', 0);
                                $pt = ProductType::where('name', $get('product_name'))->first();
                                $set('product_type_id', $pt?->id);
                                $set('price_tier', PriceTier::resolve($get('../../price_tier'))->value);
                                self::recalculateTotalPrice($set, $get);
                            }),
                        Hidden::make('product_type_id'),
                        Hidden::make('price_tier')->default(PriceTier::Retail->value),
                        Select::make('grammage')
                            ->label('Grammage (g)')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_name')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_name'))])
                            ->required()
                            ->live()
                            ->columnSpan(2)
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $tier = PriceTier::resolve($get('../../price_tier'));
                                $set('price_tier', $tier->value);
                                ProductPriceForm::applyPricesForProductType($set, $get, 'product_type_id', 'grammage', 'price', 'carton_price', $tier);
                                self::recalculateQuantity($set, $get);
                            }),
                        TextInput::make('cartons')
                            ->label(fn (Get $get): string => self::packagingPluralLabel($get))
                            ->numeric()
                            ->integer()
                            ->default(0)
                            ->minValue(0)
                            ->live()
                            ->columnSpan(2)
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateQuantity($set, $get)),
                        TextInput::make('pieces')
                            ->label('Units')
                            ->numeric()
                            ->integer()
                            ->default(0)
                            ->minValue(0)
                            ->rules(fn (Get $get): array => ((int) $get('cartons') + (int) $get('pieces')) < 1 && (int) ($get('quantity') ?? 0) < 1 ? ['min:1'] : [])
                            ->live()
                            ->columnSpan(2)
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateQuantity($set, $get)),
                        TextInput::make('quantity')
                            ->label('Total Pieces')
                            ->numeric()
                            ->integer()
                            ->readOnly()
                            ->default(0)
                            ->minValue(1)
                            ->suffix('pcs')
                            ->columnSpan(2),
                        Hidden::make('carton_quantity')
                            ->default(1),
                        TextInput::make('price')
                            ->label('Unit Price (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->nullable()
                            ->required(fn (Get $get): bool => blank($get('carton_price')) || (float) $get('carton_price') <= 0)
                            ->minValue(0.01)
                            ->live(onBlur: true)
                            ->helperText('Auto-filled from the default retail price list or derived from carton price ÷ units.')
                            ->columnSpan(3)
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get);
                                self::recalculateLineTotal($set, $get);
                            }),
                        TextInput::make('carton_price')
                            ->label('Carton Price (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->minValue(0)
                            ->nullable()
                            ->live(onBlur: true)
                            ->disabled(fn (): bool => ! (auth()->user()?->canSetTransactionCartonPrice() ?? false))
                            ->helperText(function (Get $get): string {
                                $tier = PriceTier::resolve($get('../../price_tier'));
                                $default = PriceResolver::cartonPriceForName(
                                    $get('product_name'),
                                    (int) ($get('grammage') ?? 0),
                                    null,
                                    $tier,
                                );

                                return $default === null
                                    ? 'Optional. If blank, the unit price applies to every piece.'
                                    : 'Tier default: ₦'.number_format($default, 2).'. Leave blank to use it.';
                            })
                            ->columnSpan(3)
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get);
                                self::recalculateLineTotal($set, $get);
                            }),
                        Select::make('promotion_type')
                            ->label('Promotion')
                            ->options([
                                'buy_2_get_1_free' => 'Buy 2 Get 1 Free',
                                'buy_3_get_1_free' => 'Buy 3 Get 1 Free',
                            ])
                            ->placeholder('No promotion')
                            ->nullable()
                            ->live()
                            ->columnSpan(3)
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateLineTotal($set, $get)),
                        TextInput::make('free_quantity')
                            ->label('Free Qty')
                            ->numeric()
                            ->integer()
                            ->readOnly()
                            ->default(0)
                            ->prefixIcon('heroicon-o-gift')
                            ->suffix('pcs')
                            ->helperText('Calculated from the selected promotion.')
                            ->columnSpan(3),
                        TextInput::make('line_total')
                            ->label('Line Total (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->readOnly()
                            ->dehydrated(false)
                            ->default(0)
                            ->columnSpan(4)
                            ->columnStart(9),
                    ])
                    ->helperText('Select the product and grammage first. Free Qty is calculated automatically from the promotion.')
                    ->addActionLabel('Add Product')
                    ->itemLabel(fn (array $state): ?string => filled($state['product_name'] ?? null) ? (string) $state['product_name'] : null)
                    ->columns(12)
                    ->deleteAction(fn ($action) => $action->after(fn (Set $set, Get $get) => self::recalculateTotalPrice($set, $get)))
                    ->reorderable(false)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                Tables\Columns\TextColumn::make('id')->label('Order #'),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (OrderStatus $state): string => $state->color()),
                Tables\Columns\TextColumn::make('total_price')
                    ->money('NGN'),
                Tables\Columns\TextColumn::make('created_at')
                    ->dateTime(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                //
            ])
            ->headerActions([
                CreateAction::make()
                    ->modalWidth('7xl')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['user_id'] = auth()->id();

                        unset($data['delivered_by_sales']);

                        if ($data['is_migrated_order'] ?? false) {
                            $data['status'] = 'delivered';
                        }

                        return $data;
                    })
                    ->after(function ($record): void {
                        if (! ($record->is_migrated_order ?? false)) {
                            return;
                        }

                        $customer = $record->customer;
                        $purchases = $customer->lifetime_purchases ?? [];

                        foreach ($record->products as $product) {
                            $key = $product->product_name.' - '.$product->grammage.'g';
                            $purchases[$key] = ($purchases[$key] ?? 0) + $product->quantity;
                        }

                        $customer->update(['lifetime_purchases' => $purchases]);
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('7xl')
                    ->hidden(fn (Order $record): bool => $record->status === OrderStatus::Delivered)
                    ->after(function (Order $record, array $data): void {
                        try {
                            OrderAssignmentService::completeDeliveredEdit($record, $data['delivered_by_sales'] ?? null);
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Delivery sync failed')
                                ->body($e->getMessage())
                                ->send();
                        }
                    }),
                DeleteAction::make()
                    ->visible(fn (Order $record): bool => OrderResource::canDelete($record))
                    ->modalHeading('Permanently delete this order')
                    ->modalDescription('This removes the order, its items, dispatches and history, and reverses its effects on stock, balances and lifetime purchases. This cannot be undone.')
                    ->action(function (Order $record, Action $action): void {
                        try {
                            OrderDeletionService::delete($record, auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Deletion failed')
                                ->body(collect($e->errors())->flatten()->implode(' '))
                                ->send();

                            $action->halt();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Order deleted')
                            ->body("Order #{$record->id} and all related records were removed.")
                            ->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->hidden(fn (): bool => true),
                ]),
            ]);
    }

    private static function isDeliveredSelected(mixed $status): bool
    {
        $value = $status instanceof BackedEnum ? $status->value : $status;

        return $value === OrderStatus::Delivered->value;
    }

    private static function packagingPluralLabel(Get $get): string
    {
        $productType = ProductType::where('name', $get('product_name'))->first();

        return ProductType::packagingLabel($productType, (int) ($get('grammage') ?? 0)).'s';
    }

    private static function getCartonQuantity(Get $get): int
    {
        $productType = ProductType::where('name', $get('product_name'))->first();

        return $productType?->cartonQuantityFor((int) ($get('grammage') ?? 0)) ?? 1;
    }

    private static function recalculateQuantity(Set $set, Get $get): void
    {
        $cartons = (int) ($get('cartons') ?? 0);
        $pieces = (int) ($get('pieces') ?? 0);
        $cartonQuantity = self::getCartonQuantity($get);

        $set('carton_quantity', $cartonQuantity);
        $set('quantity', ProductLinePricing::quantityFromCartons($cartons, $pieces, $cartonQuantity));
        ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get);
        self::recalculateLineTotal($set, $get);
    }

    private static function recalculateLineTotal(Set $set, Get $get): void
    {
        $lineTotal = ProductLinePricing::lineTotal([
            'product_name' => $get('product_name'),
            'grammage' => (int) ($get('grammage') ?? 0),
            'quantity' => (int) ($get('quantity') ?? 0),
            'cartons' => (int) ($get('cartons') ?? 0),
            'pieces' => (int) ($get('pieces') ?? 0),
            'carton_quantity' => (int) ($get('carton_quantity') ?? 0),
            'price' => (float) ($get('price') ?? 0),
            'carton_price' => $get('carton_price'),
            'price_tier' => PriceTier::resolve($get('price_tier') ?? $get('../../price_tier'))->value,
        ]);

        $quantity = (int) ($get('quantity') ?? 0);
        $promotionType = $get('promotion_type');
        $freeQty = 0;

        if ($promotionType === 'buy_2_get_1_free' && $quantity >= 2) {
            $freeQty = (int) floor($quantity / 2);
        } elseif ($promotionType === 'buy_3_get_1_free' && $quantity >= 3) {
            $freeQty = (int) floor($quantity / 3);
        }

        $set('free_quantity', $freeQty);
        $set('line_total', $lineTotal);
        self::recalculateTotalPrice($set, $get);
    }

    private static function recalculateTotalPrice(Set $set, Get $get): void
    {
        $products = $get('../../products');
        $isItemContext = is_array($products);

        if (! $isItemContext) {
            $products = $get('products') ?? [];
        }

        $newTotal = ProductLinePricing::total(is_array($products) ? $products : []);

        if ($isItemContext) {
            $set('../../total_price', $newTotal);
        } else {
            $set('total_price', $newTotal);
        }
    }
}
