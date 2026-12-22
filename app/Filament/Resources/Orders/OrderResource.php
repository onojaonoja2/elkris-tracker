<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Enums\PriceTier;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Filament\Traits\HasViewModal;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\User;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\DeliveryNoteExporter;
use App\Services\OrderAssignmentService;
use App\Services\OrderDeletionService;
use App\Services\OrderPaymentService;
use App\Services\OrderPricingService;
use App\Services\PriceResolver;
use App\Services\StaffOrderService;
use App\Support\AccountantScope;
use App\Support\CustomerAccountExportActions;
use App\Support\InvoicePaymentActions;
use App\Support\ProductLinePricing;
use App\Support\ProductPriceForm;
use App\Support\ProductTypeOptions;
use App\Support\StaffOrderForm;
use BackedEnum;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class OrderResource extends Resource
{
    use HasRoleBasedNavigationGroup, HasViewModal;

    protected static array $navigationRoles = ['admin', 'manager', 'general_manager', 'sales', 'rep', 'lead', 'accountant', 'general_accountant', 'auditor', 'warehouse_manager'];

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?string $navigationLabel = 'Orders';

    public static function canViewAny(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'sales', 'rep', 'lead', 'manager', 'accountant', 'general_accountant', 'auditor', 'warehouse_manager']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->hasAnyRole([
            'admin',
            'manager',
            'general_manager',
            'sales',
            'rep',
            'lead',
            'accountant',
            'general_accountant',
            'warehouse_manager',
        ]) ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        $user = auth()->user();

        return $record instanceof Order
            && $user instanceof User
            && $record->canBeDeletedBy($user);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return ! auth()->user()->hasAnyRole(['manager']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('customer_id')
                    ->label('Customer')
                    ->options(fn () => Customer::pluck('customer_name', 'id'))
                    ->searchable()
                    ->required(),
                Select::make('status')
                    ->options(OrderStatus::class)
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
                    ]),
                Select::make('delivered_by_sales')
                    ->label('Delivered By (Sales Personnel)')
                    ->helperText('Select the sales personnel who handled the delivery.')
                    ->options(fn () => User::where('role', 'sales')->active()->orderBy('name')->pluck('name', 'id'))
                    ->searchable()
                    ->visible(fn (Get $get, ?Order $record): bool => self::isDeliveredSelected($get('status')) && blank($record?->assigned_to) && ! ($record?->is_migrated_order ?? false))
                    ->required(fn (Get $get, ?Order $record): bool => self::isDeliveredSelected($get('status')) && blank($record?->assigned_to) && ! ($record?->is_migrated_order ?? false)),
                DatePicker::make('expected_delivery_date')
                    ->label('Expected Delivery Date')
                    ->native(false)
                    ->displayFormat('d/m/Y'),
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
                Section::make('Order Items')
                    ->schema([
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
                                        ProductPriceForm::applyUnitPrice($set, $get, 'product_name', 'grammage', 'price', $tier);
                                        $set('carton_price', PriceResolver::cartonPriceForName(
                                            $get('product_name'),
                                            (int) ($get('grammage') ?? 0),
                                            null,
                                            $tier,
                                        ));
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
                                    ->helperText('Auto-filled from the selected price tier or derived from carton price ÷ units. Editable when a commercial arrangement applies.')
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
                            ->reorderable(false),
                    ])
                    ->columns(1)
                    ->columnSpanFull(),
                TextInput::make('total_price')
                    ->label('Total Price (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->readOnly()
                    ->dehydrated()
                    ->default(0),
            ]);
    }

    private static function isDeliveredSelected(mixed $status): bool
    {
        $value = $status instanceof BackedEnum ? $status->value : $status;

        return $value === OrderStatus::Delivered->value;
    }

    private static function canReplacePaymentProof(Order $record): bool
    {
        $user = auth()->user();

        if (! $user || ! $record->hasPaymentProof()) {
            return false;
        }

        if ($user->hasAnyRole(['admin', 'sales', 'rep', 'lead'])) {
            return true;
        }

        $isOwner = (int) $record->user_id === (int) $user->id
            || (int) $record->assigned_to === (int) $user->id;

        return $isOwner && $user->canResubmitReceipts();
    }

    private static function paymentVerificationLabel(Order $record): string
    {
        if (! $record->requiresPaymentVerification()) {
            return 'Not Required';
        }

        if (filled($record->payment_rejection_reason)) {
            return 'Rejected';
        }

        if ($record->hasVerifiedPayment()) {
            return 'Verified';
        }

        return $record->hasPaymentProof() ? 'Pending Verification' : 'Awaiting Proof';
    }

    private static function canVerifyPayment(Order $record): bool
    {
        return (auth()->user()?->isFinanceViewer() ?? false)
            && $record->requiresPaymentVerification()
            && $record->hasPaymentProof()
            && ! $record->hasVerifiedPayment()
            && ! in_array($record->status, [OrderStatus::Cancelled, OrderStatus::Delivered], true);
    }

    private static function makeReplacePaymentProofAction(string $name = 'replacePaymentProof'): Action
    {
        return Action::make($name)
            ->label('Replace Proof')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (Order $record): bool => self::canReplacePaymentProof($record))
            ->form([
                FileUpload::make('payment_proof_path')
                    ->label('Payment Proof')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/payment-proofs')
                    ->visibility('private')
                    ->imageEditor()
                    ->required(),
            ])
            ->action(function (Order $record, array $data) {
                try {
                    OrderAssignmentService::replacePaymentProof($record, $data['payment_proof_path'], auth()->id());
                } catch (ValidationException $e) {
                    Notification::make()
                        ->danger()
                        ->title('Replacement failed')
                        ->body($e->getMessage())
                        ->send();

                    return;
                }

                Notification::make()->title('Payment proof replaced')->success()->send();
            })
            ->modalHeading('Replace Payment Proof')
            ->modalDescription('Upload a corrected proof. The previous file will be removed.');
    }

    protected static function makeDeleteOrderAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('Delete')
            ->visible(fn (Order $record): bool => self::canDelete($record))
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
            });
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

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('Order ID')->searchable(),
                TextColumn::make('customer.customer_name')->label('Customer')->searchable(),
                TextColumn::make('user.name')->label('Submitted By'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (OrderStatus $state): string => $state->color()),
                TextColumn::make('is_staff_raised')
                    ->label('Type')
                    ->badge()
                    ->state(fn (Order $record): string => $record->isStaffRaised() ? 'Staff raised' : 'Standard')
                    ->color(fn (Order $record): string => $record->isStaffRaised() ? 'info' : 'gray')
                    ->toggleable(),
                TextColumn::make('invoice.number')
                    ->label('Invoice')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('invoice_status')
                    ->label('Invoice Status')
                    ->badge()
                    ->state(fn (Order $record): string => $record->invoice?->status?->getLabel() ?? '—')
                    ->color(fn (Order $record): string => $record->invoice?->status?->color() ?? 'gray')
                    ->toggleable(),
                TextColumn::make('invoice_flag')
                    ->label('Flag')
                    ->badge()
                    ->state(fn (Order $record): string => $record->invoice?->isFlagged()
                        ? 'Flagged'
                        : ($record->invoice?->flag_resolved_at ? 'Resolved' : '—'))
                    ->color(fn (Order $record): string => $record->invoice?->isFlagged()
                        ? 'danger'
                        : ($record->invoice?->flag_resolved_at ? 'success' : 'gray'))
                    ->toggleable(),
                TextColumn::make('deliveryNote.number')
                    ->label('Delivery Note')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('total_price')
                    ->money('NGN'),
                TextColumn::make('payment_proof_status')
                    ->label('Payment Proof')
                    ->badge()
                    ->state(fn (Order $record): bool => $record->hasPaymentProof())
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Uploaded' : 'Missing')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),

                TextColumn::make('payment_verification_status')
                    ->label('Payment Verification')
                    ->badge()
                    ->state(fn (Order $record): string => self::paymentVerificationLabel($record))
                    ->color(fn (string $state): string => match ($state) {
                        'Verified' => 'success',
                        'Rejected' => 'danger',
                        'Pending Verification' => 'warning',
                        'Awaiting Proof' => 'info',
                        default => 'gray',
                    })
                    ->toggleable(),
                TextColumn::make('created_at')
                    ->label('Submitted Date')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('expected_delivery_date')
                    ->label('Expected Delivery')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->headerActions([
                StaffOrderForm::action(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(OrderStatus::class),
                Filter::make('order_type')
                    ->label('Order Type')
                    ->form([
                        Select::make('order_type')
                            ->options([
                                'one_time' => 'One-Time Order',
                                'repeat' => 'Repeat Order (2+)',
                            ])->placeholder('All'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        if (empty($data['order_type'])) {
                            return $query;
                        }

                        return $query->whereHas('customer', function ($q) use ($data) {
                            $subQuery = Order::select('customer_id')
                                ->whereNotNull('customer_id')
                                ->groupBy('customer_id')
                                ->selectRaw('customer_id, COUNT(*) as order_count');

                            if ($data['order_type'] === 'one_time') {
                                $subQuery->having('order_count', 1);
                            } else {
                                $subQuery->having('order_count', '>', 1);
                            }

                            $q->whereIn('id', $subQuery->pluck('customer_id'));
                        });
                    }),
                Filter::make('created_at')
                    ->form([
                        DatePicker::make('created_from')
                            ->closeOnDateSelection()
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        DatePicker::make('created_until')
                            ->closeOnDateSelection()
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                    ])
                    ->default(fn (): array => (auth()->user()?->canViewAllOrders() ?? false)
                        ? []
                        : [
                            'created_from' => now()->startOfDay(),
                            'created_until' => now()->endOfDay(),
                        ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['created_from'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '>=', $date),
                            )
                            ->when(
                                $data['created_until'] ?? null,
                                fn (Builder $query, $date): Builder => $query->whereDate('created_at', '<=', $date),
                            );
                    }),
            ])
            ->recordActions([
                HasViewModal::getViewActionForResource(static::class),

                Action::make('deliveryNotePdf')
                    ->label('Delivery Note')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->visible(fn (Order $record): bool => $record->deliveryNote !== null)
                    ->action(fn (Order $record) => DeliveryNoteExporter::download($record->deliveryNote)),

                Action::make('viewInvoice')
                    ->label('View Invoice')
                    ->icon('heroicon-o-document-text')
                    ->color('info')
                    ->url(fn (Order $record): ?string => $record->invoice
                        ? InvoiceResource::getUrl('view', ['record' => $record->invoice->id])
                        : null)
                    ->visible(fn (Order $record): bool => $record->invoice !== null),

                Action::make('customerAccount')
                    ->label('Customer Account')
                    ->icon('heroicon-o-banknotes')
                    ->color('info')
                    ->visible(fn (Order $record): bool => $record->customer !== null)
                    ->modalHeading(fn (Order $record): string => 'Customer Account — '.($record->customer?->customer_name ?? ''))
                    ->modalContent(fn (Order $record) => view('filament.customer-account-modal', ['customer' => $record->customer]))
                    ->modalFooterActions(fn (Order $record): array => [
                        InvoicePaymentActions::forCustomer('redeemOrderAccountPayment')->cancelParentActions(),
                        CustomerAccountExportActions::pdf('exportOrderAccountPdf'),
                        CustomerAccountExportActions::xlsx('exportOrderAccountXlsx'),
                        Action::make('closeCustomerAccountModal')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('confirmStaffDelivery')
                    ->label('Confirm Delivery')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Order $record): bool => $record->isStaffRaised()
                        && ! in_array($record->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true)
                        && ((auth()->user()?->canRaiseStaffOrders() ?? false)
                            || (auth()->user()?->hasAnyRole(['admin', 'manager', 'general_manager']) ?? false)))
                    ->modalHeading('Confirm Fulfilment & Payment')
                    ->modalDescription(function (Order $record): string {
                        $invoice = $record->invoice;

                        if (! $invoice) {
                            return 'Record the payment received or select No Payment, then mark this order as delivered.';
                        }

                        return "Invoice {$invoice->number} — Outstanding balance: ₦"
                            .number_format($invoice->outstandingBalance(), 2)
                            .'. Full payment settles the balance; Partial records the amount entered and leaves the remainder pending; No Payment marks the order delivered without recording a receipt.';
                    })
                    ->form([
                        Select::make('payment_status')
                            ->label('Payment Status')
                            ->options([
                                'full' => 'Full Payment',
                                'partial' => 'Partial Payment',
                                'no_payment' => 'No Payment',
                            ])
                            ->default('full')
                            ->required()
                            ->live(),
                        TextInput::make('amount_paid')
                            ->label('Amount Paid (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->minValue(0.01)
                            ->visible(fn (Get $get): bool => $get('payment_status') === 'partial')
                            ->required(fn (Get $get): bool => $get('payment_status') === 'partial')
                            ->helperText('Must be less than the outstanding invoice balance.'),
                        Select::make('payment_method')
                            ->label('Payment Method')
                            ->options([
                                'bank_transfer' => 'Bank Transfer',
                                'cash' => 'Cash',
                                'cheque' => 'Cheque',
                                'pos' => 'POS',
                                'mobile_money' => 'Mobile Money',
                            ])
                            ->default('bank_transfer')
                            ->visible(fn (Get $get): bool => in_array($get('payment_status'), ['full', 'partial'], true))
                            ->required(fn (Get $get): bool => in_array($get('payment_status'), ['full', 'partial'], true)),
                        DatePicker::make('payment_date')
                            ->label('Payment Date')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->visible(fn (Get $get): bool => in_array($get('payment_status'), ['full', 'partial'], true))
                            ->required(fn (Get $get): bool => in_array($get('payment_status'), ['full', 'partial'], true)),
                        TextInput::make('reference')
                            ->label('Reference (optional)')
                            ->maxLength(255)
                            ->visible(fn (Get $get): bool => in_array($get('payment_status'), ['full', 'partial'], true)),
                    ])
                    ->action(function (Order $record, array $data): void {
                        try {
                            $order = StaffOrderService::confirmDelivery($record, auth()->user(), $data);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Fulfilment confirmation failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        $invoice = $order->invoice;

                        $body = match (true) {
                            ! $invoice => "Order #{$order->id} is marked as delivered.",
                            ($data['payment_status'] ?? null) === 'no_payment' => "Order #{$order->id} is marked as delivered without payment. Invoice {$invoice->number} is {$invoice->status->getLabel()} with a balance of ₦".number_format((float) $invoice->balance, 2).'.',
                            default => "Payment recorded for Order #{$order->id}. Invoice {$invoice->number} is {$invoice->status->getLabel()} with a balance of ₦".number_format((float) $invoice->balance, 2).'.',
                        };

                        Notification::make()
                            ->success()
                            ->title('Order fulfilled')
                            ->body($body)
                            ->send();
                    }),

                Action::make('uploadPaymentProof')
                    ->label('Upload Payment Proof')
                    ->icon('heroicon-o-document-arrow-up')
                    ->color('warning')
                    ->visible(fn (Order $record): bool => ! $record->hasPaymentProof()
                        && auth()->user()->hasAnyRole(['admin', 'sales', 'rep', 'lead']))
                    ->form([
                        FileUpload::make('payment_proof_path')
                            ->label('Payment Proof')
                            ->image()
                            ->maxSize(2048)
                            ->disk('s3')
                            ->directory('receipts/payment-proofs')
                            ->visibility('private')
                            ->imageEditor()
                            ->required(),
                    ])
                    ->action(function (Order $record, array $data) {
                        try {
                            OrderAssignmentService::attachPaymentProof($record, $data['payment_proof_path'], auth()->id());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Upload failed')
                                ->body($e->getMessage())
                                ->send();

                            return;
                        }

                        Notification::make()->title('Payment proof uploaded')->success()->send();
                    })
                    ->modalHeading('Upload Payment Proof')
                    ->modalDescription('Attach proof of payment for this order.'),

                Action::make('viewPaymentProof')
                    ->label('View Payment Proof')
                    ->icon('heroicon-o-photo')
                    ->color('info')
                    ->visible(fn (Order $record): bool => $record->hasPaymentProof())
                    ->modalContent(fn (Order $record) => view('filament.payment-proof', ['record' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalFooterActions(fn (Order $record): array => [
                        ...(self::canReplacePaymentProof($record) ? [self::makeReplacePaymentProofAction('replaceProofFromPreview')->cancelParentActions()] : []),
                        Action::make('closePreview')
                            ->label('Close')
                            ->color('gray')
                            ->close(),
                    ]),

                self::makeReplacePaymentProofAction(),

                Action::make('verifyPayment')
                    ->label('Verify Payment')
                    ->icon('heroicon-o-check-badge')
                    ->color('success')
                    ->visible(fn (Order $record): bool => self::canVerifyPayment($record))
                    ->requiresConfirmation()
                    ->modalHeading('Verify Order Payment')
                    ->modalDescription('Confirm this payment. Warehouse orders will be routed for fulfilment and held-stock orders will be cleared for delivery.')
                    ->action(function (Order $record): void {
                        try {
                            OrderPaymentService::verify($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Payment verification failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Payment verified')->send();
                    }),

                Action::make('rejectPayment')
                    ->label('Reject Payment')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Order $record): bool => self::canVerifyPayment($record))
                    ->form([
                        Textarea::make('reason')
                            ->label('Rejection Reason')
                            ->required(),
                    ])
                    ->action(function (Order $record, array $data): void {
                        try {
                            OrderPaymentService::reject($record, auth()->user(), $data['reason']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Payment rejection failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->warning()->title('Payment rejected')->send();
                    }),

                Action::make('adjustCartonPrice')
                    ->label('Adjust Carton Price')
                    ->icon('heroicon-o-banknotes')
                    ->color('warning')
                    ->visible(fn (Order $record): bool => (auth()->user()?->canSetTransactionCartonPrice() ?? false)
                        && ! in_array($record->status, [OrderStatus::Delivered, OrderStatus::Cancelled], true))
                    ->form(function (Order $record): array {
                        $record->loadMissing('products');

                        return [
                            Repeater::make('prices')
                                ->label('Order Items')
                                ->schema([
                                    Hidden::make('product_id'),
                                    TextInput::make('product')
                                        ->label('Product')
                                        ->disabled()
                                        ->dehydrated(false),
                                    TextInput::make('quantity')
                                        ->label('Total Pieces')
                                        ->disabled()
                                        ->dehydrated(false),
                                    TextInput::make('carton_price')
                                        ->label('Carton Price (₦)')
                                        ->numeric()
                                        ->prefix('₦')
                                        ->minValue(0)
                                        ->nullable()
                                        ->helperText('Leave blank to use the system default, if one exists.'),
                                ])
                                ->default(fn (): array => $record->products->map(fn ($product): array => [
                                    'product_id' => $product->id,
                                    'product' => $product->product_name.' ('.ProductType::formatGrammage(ProductType::find($product->product_type_id), (int) $product->grammage).')',
                                    'quantity' => $product->quantity,
                                    'carton_price' => $product->carton_price,
                                ])->all())
                                ->addable(false)
                                ->deletable(false)
                                ->reorderable(false),
                        ];
                    })
                    ->action(function (Order $record, array $data): void {
                        $prices = collect($data['prices'] ?? [])
                            ->mapWithKeys(fn (array $line): array => [
                                (int) ($line['product_id'] ?? 0) => $line['carton_price'] ?? null,
                            ])
                            ->all();

                        try {
                            OrderPricingService::setCartonPrices($record, $prices, auth()->user());
                        } catch (ValidationException $e) {
                            Notification::make()
                                ->danger()
                                ->title('Carton prices could not be updated')
                                ->body(collect($e->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title('Carton prices updated')
                            ->body('The order total has been recalculated.')
                            ->send();
                    })
                    ->modalHeading('Adjust Carton Prices')
                    ->modalDescription('Set a carton price for this transaction. This overrides the system-wide default for this order only.')
                    ->modalSubmitActionLabel('Save Carton Prices'),

                Action::make('view_customer')
                    ->label('View Customer')
                    ->icon('heroicon-o-user')
                    ->color('info')
                    ->modalHeading('Customer Information')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->infolist(function (Order $record) {
                        $entries = [
                            TextEntry::make('customer.customer_name')->label('Name'),
                            TextEntry::make('customer.phone_number')->label('Phone'),
                            TextEntry::make('customer.address')->label('Address'),
                            TextEntry::make('customer.city')->label('City'),
                            TextEntry::make('customer.state')->label('State'),
                            TextEntry::make('customer.diabetic_awareness')->label('Diabetic Awareness'),
                        ];

                        foreach ($record->products as $product) {
                            $entries[] = TextEntry::make("product_{$product->id}_name")
                                ->label('Product')
                                ->default($product->product_name);
                            $entries[] = TextEntry::make("product_{$product->id}_grammage")
                                ->label('Weight')
                                ->default(ProductType::formatGrammage(ProductType::find($product->product_type_id), (int) $product->grammage));
                            $entries[] = TextEntry::make("product_{$product->id}_size")
                                ->label('Size')
                                ->default($product->size ?? 'N/A');
                            $entries[] = TextEntry::make("product_{$product->id}_price")
                                ->label('Unit Price')
                                ->money('NGN')
                                ->default($product->price);
                            $entries[] = TextEntry::make("product_{$product->id}_qty")
                                ->label('Paid Qty')
                                ->default($product->quantity);
                            if ($product->free_quantity > 0) {
                                $entries[] = TextEntry::make("product_{$product->id}_free")
                                    ->label('Free Qty')
                                    ->default($product->free_quantity)
                                    ->color('success');
                                $entries[] = TextEntry::make("product_{$product->id}_total")
                                    ->label('Total Qty')
                                    ->default($product->quantity + $product->free_quantity);
                            }
                            if ($product->promotion_type) {
                                $entries[] = TextEntry::make("product_{$product->id}_promo")
                                    ->label('Promotion')
                                    ->default(ucwords(str_replace('_', ' ', $product->promotion_type)))
                                    ->badge()
                                    ->color('info');
                            }
                        }

                        return $entries;
                    }),
                EditAction::make()
                    ->modalWidth('7xl')
                    ->visible(fn () => auth()->user()->hasAnyRole(['admin', 'sales']))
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

                self::makeDeleteOrderAction(),
            ])
            ->toolbarActions([
                BulkAction::make('deleteOrders')
                    ->label('Delete Orders')
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalHeading('Permanently delete selected orders')
                    ->modalDescription('Every selected order, its items, dispatches and history will be removed and its effects on stock, balances and lifetime purchases reversed. This cannot be undone.')
                    ->visible(fn (): bool => self::canDeleteAny())
                    ->action(function (Collection $records): void {
                        $deleted = 0;
                        $failures = [];

                        foreach ($records as $record) {
                            try {
                                OrderDeletionService::delete($record, auth()->id());
                                $deleted++;
                            } catch (ValidationException $e) {
                                $failures[] = "Order #{$record->id}: ".collect($e->errors())->flatten()->implode(' ');
                            }
                        }

                        if ($deleted > 0) {
                            Notification::make()
                                ->success()
                                ->title("{$deleted} order(s) deleted")
                                ->send();
                        }

                        if ($failures !== []) {
                            Notification::make()
                                ->danger()
                                ->title('Some orders were not deleted')
                                ->body(implode(PHP_EOL, $failures))
                                ->send();
                        }
                    })
                    ->deselectRecordsAfterCompletion(),

                Action::make('export')
                    ->label('Export Orders')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('info')
                    ->action(function ($livewire) {
                        return response()->streamDownload(function () use ($livewire) {
                            $file = fopen('php://output', 'w');
                            fputcsv($file, ['Order ID', 'Customer', 'Submitted By', 'Status', 'Products', 'Total Price', 'Submitted Date', 'Expected Delivery']);

                            $livewire->getFilteredTableQuery()
                                ->with(['customer', 'user', 'products'])
                                ->orderBy('created_at', 'desc')
                                ->chunk(100, function ($orders) use ($file) {
                                    foreach ($orders as $order) {
                                        $products = $order->products->map(fn ($p) => "{$p->product_name} (".ProductType::formatGrammage(ProductType::find($p->product_type_id), (int) $p->grammage).") x{$p->quantity}")->implode(', ');
                                        fputcsv($file, [
                                            $order->id,
                                            $order->customer?->customer_name ?? 'N/A',
                                            $order->user?->name ?? 'N/A',
                                            $order->status->getLabel(),
                                            $products,
                                            number_format($order->total_price, 2),
                                            $order->created_at->format('d/m/Y H:i'),
                                            $order->expected_delivery_date ? Carbon::parse($order->expected_delivery_date)->format('d/m/Y') : 'N/A',
                                        ]);
                                    }
                                });

                            fclose($file);
                        }, 'orders_export_'.Carbon::now()->format('Y_m_d_H_i_s').'.csv', [
                            'Content-Type' => 'text/csv',
                            'Content-Disposition' => 'attachment',
                        ]);
                    }),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        if ($user?->hasAnyRole(['admin', 'sales', 'accountant', 'general_accountant', 'auditor'])) {
            $query = parent::getEloquentQuery();

            if ($user->hasRole('accountant')) {
                $scope = AccountantScope::for($user);

                if ($scope->isScoped()) {
                    $scope->applyToOrders($query);
                    $query->orWhere('user_id', $user->id);
                }
            }

            return $query;
        }

        if ($user?->canViewAllOrders()) {
            return parent::getEloquentQuery();
        }

        // Reps/Leads/other Warehouse managers see only theirs
        return parent::getEloquentQuery()->where('user_id', $user?->id);
    }

    protected static function getViewRelations(): array
    {
        return [
            'products' => [
                'label' => 'Order Products',
                'columns' => ['product_name', 'grammage', 'cartons', 'pieces', 'quantity', 'price', 'carton_price'],
            ],
            'deliveryStops' => [
                'label' => 'Delivery Stops',
                'columns' => ['sequence', 'status', 'recipient_name', 'delivered_at'],
            ],
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageOrders::route('/'),
        ];
    }
}
