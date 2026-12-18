<?php

namespace App\Support;

use App\Enums\PriceTier;
use App\Models\Customer;
use App\Models\ProductType;
use App\Models\State;
use App\Models\Warehouse;
use App\Rules\ElevenDigitPhoneNumber;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\CustomerAccountService;
use App\Services\InvoiceSettingsService;
use App\Services\PriceResolver;
use App\Services\StaffOrderService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

class StaffOrderForm
{
    public static function action(string $name = 'createStaffOrder'): Action
    {
        return Action::make($name)
            ->label('Create Order')
            ->icon('heroicon-o-plus-circle')
            ->color('primary')
            ->visible(fn (): bool => auth()->user()?->canRaiseStaffOrders() ?? false)
            ->modalWidth('7xl')
            ->modalHeading('Raise New Order')
            ->modalDescription('Create an order for an existing or new customer. Stock is deducted from the selected warehouse immediately and an invoice and delivery note are generated.')
            ->modalSubmitActionLabel('Create Order')
            ->form(self::components())
            ->action(function (array $data): void {
                try {
                    $order = StaffOrderService::create($data, auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()
                        ->danger()
                        ->title('Order creation failed')
                        ->body(collect($exception->errors())->flatten()->filter()->implode(' '))
                        ->send();

                    return;
                }

                $invoice = $order->invoice;
                $deliveryNote = $order->deliveryNote;

                $body = "Order #{$order->id} created for {$order->customer?->customer_name}. "
                    .'Delivery note: '.($deliveryNote?->number ?? 'N/A').'. '
                    .'Invoice: '.($invoice?->number ?? 'N/A').' ('.($invoice?->status?->getLabel() ?? 'N/A').').';

                if ($invoice?->isFlagged()) {
                    Notification::make()
                        ->warning()
                        ->title('Order created — invoice flagged for review')
                        ->body($body.' '.$invoice->flag_reason)
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('Order created')
                    ->body($body)
                    ->send();
            });
    }

    /**
     * @return array<int, mixed>
     */
    public static function components(): array
    {
        return [
            Section::make('Customer & Source')
                ->schema([
                    Select::make('customer_id')
                        ->label('Customer')
                        ->options(fn (): array => Customer::query()->orderBy('customer_name')->pluck('customer_name', 'id')->all())
                        ->searchable()
                        ->live()
                        ->afterStateUpdated(function (Set $set, mixed $state): void {
                            if (filled($state)) {
                                $set('new_customer_name', null);
                                $set('new_customer_phone', null);
                                $set('new_customer_state_id', null);
                            }
                        })
                        ->placeholder('Select an existing customer'),
                    Select::make('warehouse_id')
                        ->label('Source Warehouse')
                        ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                        ->default(fn (): ?int => auth()->user()?->warehousesInCharge()->where('is_active', true)->orderBy('id')->value('id'))
                        ->searchable()
                        ->required(),
                    TextInput::make('new_customer_name')
                        ->label('Or New Customer Name')
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(fn (Set $set, mixed $state): mixed => filled($state) ? $set('customer_id', null) : null)
                        ->visible(fn (Get $get): bool => blank($get('customer_id')))
                        ->required(fn (Get $get): bool => blank($get('customer_id'))),
                    TextInput::make('new_customer_phone')
                        ->label('New Customer Phone')
                        ->tel()
                        ->maxLength(11)
                        ->rule(new ElevenDigitPhoneNumber)
                        ->visible(fn (Get $get): bool => blank($get('customer_id'))),
                    Select::make('new_customer_state_id')
                        ->label('New Customer State')
                        ->options(fn (): array => State::pluck('name', 'id')->all())
                        ->searchable()
                        ->visible(fn (Get $get): bool => blank($get('customer_id'))),
                    Select::make('price_tier')
                        ->label('Price Tier')
                        ->options(PriceTier::options())
                        ->default(PriceTier::Retail->value)
                        ->selectablePlaceholder(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated(function (Set $set, Get $get, mixed $state): void {
                            $tier = PriceTier::resolve($state);

                            foreach ($get('items') ?? [] as $key => $line) {
                                if (! is_array($line)) {
                                    continue;
                                }

                                $productType = ProductType::where('name', $line['product_name'] ?? null)->first();
                                $grammage = (int) ($line['grammage'] ?? 0);

                                $set("items.{$key}.price_tier", $tier->value);

                                if (! $productType || $grammage <= 0) {
                                    continue;
                                }

                                $price = PriceResolver::unitPrice($productType, $grammage, null, $tier);

                                if ($price !== null) {
                                    $set("items.{$key}.price", $price);
                                }

                                $set("items.{$key}.carton_price", PriceResolver::cartonPrice($productType, $grammage, null, $tier));
                            }

                            self::recalculateTotalPrice($set, $get);
                        }),
                    DatePicker::make('expected_delivery_date')
                        ->label('Expected Delivery Date')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    Select::make('office_key')
                        ->label('Invoice Office Address')
                        ->options(fn (): array => InvoiceSettingsService::officeOptions())
                        ->default(fn (): ?string => InvoiceSettingsService::defaultOfficeKey())
                        ->searchable()
                        ->nullable()
                        ->visible(fn (): bool => InvoiceSettingsService::officeOptions() !== [])
                        ->helperText('Leave blank to use the admin default office.'),
                    TextInput::make('agent_number')
                        ->label('Agent Number (optional)')
                        ->tel()
                        ->maxLength(50)
                        ->nullable()
                        ->helperText('Optional second contact number shown on the invoice.'),
                    Text::make(function (Get $get): HtmlString {
                        $customer = filled($get('customer_id')) ? Customer::find($get('customer_id')) : null;

                        if (! $customer) {
                            return new HtmlString('<p class="text-sm text-gray-500">Select an existing customer to view their details, invoices, payments and outstanding balance.</p>');
                        }

                        $details = '<div class="mb-2 grid grid-cols-2 gap-2 rounded-lg border border-gray-200 p-2 text-sm md:grid-cols-4">'
                            .'<div><span class="block text-xs uppercase text-gray-500">Customer</span><strong>'.e($customer->customer_name).'</strong></div>'
                            .'<div><span class="block text-xs uppercase text-gray-500">Phone</span>'.e($customer->phone_number ?? '—').'</div>'
                            .'<div><span class="block text-xs uppercase text-gray-500">City / State</span>'.e(trim(($customer->city ?? '—').' / '.($customer->state ?? '—'))).'</div>'
                            .'<div><span class="block text-xs uppercase text-gray-500">Address</span>'.e($customer->address ?? '—').'</div>'
                            .'</div>';

                        return new HtmlString($details.CustomerAccountService::renderSummaryHtml($customer, true));
                    })->columnSpanFull(),
                ])
                ->columns(2)
                ->columnSpanFull(),
            Section::make('Order Items')
                ->schema([
                    Repeater::make('items')
                        ->label('Products')
                        ->schema([
                            Select::make('product_name')
                                ->label('Product')
                                ->options(fn (): array => ProductTypeOptions::forAgentsByName())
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
                                    $set('promotion_type', null);
                                    $set('free_quantity', 0);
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
                            Hidden::make('carton_quantity')->default(1),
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
                        ->addActionLabel('Add Product')
                        ->defaultItems(1)
                        ->minItems(1)
                        ->required()
                        ->helperText('Select the product and grammage first. Free Qty is calculated automatically from the promotion.')
                        ->itemLabel(fn (array $state): ?string => filled($state['product_name'] ?? null) ? (string) $state['product_name'] : null)
                        ->columns(12)
                        ->reorderable(false)
                        ->columnSpanFull(),
                    TextInput::make('total_price')
                        ->label('Order Total (₦)')
                        ->numeric()
                        ->prefix('₦')
                        ->readOnly()
                        ->dehydrated(false)
                        ->default(0),
                ])
                ->columnSpanFull(),
            Section::make('Delivery & Notes')
                ->schema([
                    Textarea::make('delivery_details')
                        ->label('Delivery Details / Notes')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columnSpanFull(),
        ];
    }

    private static function packagingPluralLabel(Get $get): string
    {
        $productType = ProductType::where('name', $get('product_name'))->first();

        return ProductType::packagingLabel($productType, (int) ($get('grammage') ?? 0)).'s';
    }

    private static function recalculateQuantity(Set $set, Get $get): void
    {
        $cartons = (int) ($get('cartons') ?? 0);
        $pieces = (int) ($get('pieces') ?? 0);
        $productType = ProductType::where('name', $get('product_name'))->first();
        $cartonQuantity = $productType?->cartonQuantityFor((int) ($get('grammage') ?? 0)) ?? 1;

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
        $items = $get('../../items');
        $isItemContext = is_array($items);

        if (! $isItemContext) {
            $items = $get('items') ?? [];
        }

        $newTotal = ProductLinePricing::total(is_array($items) ? $items : []);

        if ($isItemContext) {
            $set('../../total_price', $newTotal);
        } else {
            $set('total_price', $newTotal);
        }
    }
}
