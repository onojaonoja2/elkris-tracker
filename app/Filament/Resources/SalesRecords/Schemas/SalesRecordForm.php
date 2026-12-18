<?php

namespace App\Filament\Resources\SalesRecords\Schemas;

use App\Enums\PriceTier;
use App\Models\Customer;
use App\Models\ProductType;
use App\Models\SalesRecord;
use App\Models\State;
use App\Models\Warehouse;
use App\Rules\ElevenDigitPhoneNumber;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\PriceResolver;
use App\Support\ProductLinePricing;
use App\Support\ProductPriceForm;
use App\Support\ProductTypeOptions;
use App\Support\WarehouseOptions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class SalesRecordForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('vendor_name')
                    ->label('Market / Vendor Name')
                    ->visible(fn () => auth()->user()->hasRole('open_market'))
                    ->required(fn () => auth()->user()->hasRole('open_market'))
                    ->maxLength(255),

                TextInput::make('business_name')
                    ->label('Business Name (Restaurant / Hotel / Supermarket)')
                    ->visible(fn () => auth()->user()->hasRole('retail_market'))
                    ->required(fn () => auth()->user()->hasRole('retail_market'))
                    ->maxLength(255),

                Toggle::make('is_credit')
                    ->label('Credit Sale?')
                    ->helperText('Toggle on if the customer will pay later')
                    ->default(false)
                    ->live()
                    ->columnSpanFull(),

                Select::make('price_tier')
                    ->label('Price Tier')
                    ->options(PriceTier::options())
                    ->default(PriceTier::Retail->value)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get, mixed $state) => self::applyTierToProducts($set, $get, $state))
                    ->columnSpanFull(),

                Radio::make('stock_source')
                    ->label('Stock Source')
                    ->options(function (): array {
                        $user = auth()->user();

                        if ($user->hasRole('merchandiser')) {
                            return array_filter([
                                'distributor' => $user->distributor_id ? 'Distributor inventory' : null,
                                'warehouse' => Warehouse::miniForAgent($user) ? 'Mini warehouse' : null,
                                'held' => 'Stock at hand',
                            ]);
                        }

                        if ($user->isRegionalManager()) {
                            return array_filter([
                                'held' => 'Stock at hand',
                                'warehouse' => WarehouseOptions::forRegionalManager($user) !== []
                                    ? 'Fulfil from warehouse'
                                    : null,
                            ]);
                        }

                        return [
                            'held' => 'Stock at hand',
                            'warehouse' => 'Request stock from warehouse',
                        ];
                    })
                    ->default(function (): string {
                        $user = auth()->user();

                        if ($user->hasRole('merchandiser')) {
                            return $user->distributor_id ? 'distributor' : 'held';
                        }

                        if ($user->hasAnyRole(['community_sales_representative', 'area_sales_manager', 'regional_manager'])) {
                            return 'held';
                        }

                        return 'warehouse';
                    })
                    ->helperText(fn (): string => auth()->user()->isRegionalManager()
                        ? 'Choose whether this sale is fulfilled from stock at hand or directly from a warehouse assigned to you.'
                        : 'Choose whether this sale is fulfilled from held stock, a mini warehouse or the assigned distributor inventory.')
                    ->live()
                    ->required(fn () => auth()->user()->hasAnyRole(['community_sales_representative', 'area_sales_manager', 'regional_manager', 'open_market', 'retail_market', 'merchandiser']))
                    ->visible(fn () => auth()->user()->hasAnyRole(['community_sales_representative', 'area_sales_manager', 'regional_manager', 'open_market', 'retail_market', 'merchandiser']))
                    ->disabled(fn (?SalesRecord $record) => $record !== null)
                    ->columnSpanFull(),

                Select::make('warehouse_id')
                    ->label('Fulfilling Warehouse')
                    ->helperText(fn (): string => auth()->user()->isRegionalManager()
                        ? 'Stock will be deducted from this warehouse when the sale is submitted.'
                        : 'Stock will be allocated from this warehouse upon approval.')
                    ->options(function (): array {
                        $user = auth()->user();

                        if ($user->hasRole('merchandiser')) {
                            return collect([Warehouse::miniForAgent($user)])
                                ->filter()
                                ->pluck('name', 'id')
                                ->all();
                        }

                        if ($user->isRegionalManager()) {
                            return WarehouseOptions::forRegionalManager($user);
                        }

                        if ($user->hasAnyRole(['community_sales_representative', 'area_sales_manager'])) {
                            return WarehouseOptions::forAgent($user);
                        }

                        return WarehouseOptions::for();
                    })
                    ->searchable()
                    ->required(fn (Get $get): bool => auth()->user()->hasAnyRole(['community_sales_representative', 'area_sales_manager', 'regional_manager', 'open_market', 'retail_market', 'merchandiser']) && $get('stock_source') === 'warehouse')
                    ->visible(fn (Get $get): bool => auth()->user()->hasRole('admin')
                        || (auth()->user()->hasAnyRole(['community_sales_representative', 'area_sales_manager', 'regional_manager', 'open_market', 'retail_market', 'merchandiser']) && $get('stock_source') === 'warehouse'))
                    ->columnSpanFull(),

                Section::make('Customer Information')
                    ->description('Required for credit sales, optional for paid sales.')
                    ->schema([
                        Select::make('customer_id')
                            ->label('Customer')
                            ->relationship('customer', 'customer_name')
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Set $set, $state) {
                                $set('customer_state_id', null);

                                if (! $state) {
                                    return;
                                }

                                $customer = Customer::find($state);
                                $set('customer_name', $customer?->customer_name);
                                $set('customer_phone', $customer?->phone_number);
                            })
                            ->visible(fn (Get $get) => (bool) $get('is_credit')),

                        Select::make('customer_state_id')
                            ->label('Customer State')
                            ->options(fn (): array => State::pluck('name', 'id')->all())
                            ->searchable()
                            ->visible(fn (Get $get): bool => (bool) $get('is_credit') && blank($get('customer_id')))
                            ->required(fn (Get $get): bool => (bool) $get('is_credit') && blank($get('customer_id')))
                            ->exists('states', 'id'),

                        TextInput::make('customer_name')
                            ->label('Customer Name')
                            ->required(fn (Get $get) => (bool) $get('is_credit'))
                            ->maxLength(255),

                        TextInput::make('customer_phone')
                            ->label('Customer Phone')
                            ->tel()
                            ->maxLength(11)
                            ->rule(new ElevenDigitPhoneNumber),

                        DatePicker::make('expected_collection_date')
                            ->label('Expected Collection Date')
                            ->required()
                            ->native(false)
                            ->minDate(now()->toDateString())
                            ->visible(fn (Get $get) => (bool) $get('is_credit')),
                    ])
                    ->columns(3)
                    ->columnSpanFull(),

                Section::make('Products Sold')
                    ->description('Add the products sold in this transaction.')
                    ->schema([
                        Repeater::make('products')
                            ->schema([
                                Select::make('product_name')
                                    ->label('Product')
                                    ->options(fn () => ProductTypeOptions::forAgentsByName())
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get) {
                                        $set('grammage', null);
                                        $set('cartons', 0);
                                        $set('pieces', 0);
                                        $set('carton_price', null);
                                        self::recalculateQuantity($set, $get);
                                    }),

                                Select::make('grammage')
                                    ->label('Weight')
                                    ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_name')))
                                    ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_name'))])
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get): void {
                                        ProductPriceForm::applyUnitPrice($set, $get, 'product_name', 'grammage', 'price', $get('../../price_tier'));
                                        $set('carton_price', null);
                                        self::recalculateQuantity($set, $get);
                                    }),

                                TextInput::make('cartons')
                                    ->label(fn (Get $get): string => self::packagingPluralLabel($get))
                                    ->numeric()
                                    ->integer()
                                    ->default(0)
                                    ->minValue(0)
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateQuantity($set, $get)),

                                TextInput::make('pieces')
                                    ->label('Units')
                                    ->numeric()
                                    ->integer()
                                    ->default(0)
                                    ->minValue(0)
                                    ->rules(fn (Get $get): array => ((int) $get('cartons') + (int) $get('pieces')) < 1 && (int) ($get('quantity') ?? 0) < 1 ? ['min:1'] : [])
                                    ->live()
                                    ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateQuantity($set, $get)),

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
                                    ->prefix('₦')
                                    ->nullable()
                                    ->required(fn (Get $get): bool => blank($get('carton_price')) || (float) $get('carton_price') <= 0)
                                    ->minValue(0)
                                    ->live(onBlur: true)
                                    ->helperText('Auto-filled from the selected price tier or derived from carton price ÷ units. Editable when a commercial arrangement applies.')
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
                                    ->afterStateUpdated(function (Set $set, Get $get): void {
                                        ProductPriceForm::applyUnitPriceFromCartonPriceIfMissing($set, $get);
                                        self::recalculateLineTotal($set, $get);
                                    }),

                                TextInput::make('line_total')
                                    ->label('Line Total (₦)')
                                    ->numeric()
                                    ->prefix('₦')
                                    ->readOnly()
                                    ->dehydrated(false)
                                    ->default(0),
                            ])
                            ->columns(8)
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateTotalPrice($set, $get))
                            ->deleteAction(fn ($action) => $action->after(fn (Set $set, Get $get) => self::recalculateTotalPrice($set, $get)))
                            ->reorderable(false),
                    ])
                    ->columnSpanFull(),

                FileUpload::make('receipt_path')
                    ->label('Upload Payment Receipt / Slip')
                    ->image()
                    ->maxSize(2048)
                    ->disk('s3')
                    ->directory('receipts/sales-records')
                    ->visibility('private')
                    ->imageEditor()
                    ->required(fn (Get $get) => ! (bool) $get('is_credit'))
                    ->visible(fn (Get $get) => ! (bool) $get('is_credit'))
                    ->columnSpanFull(),

                FileUpload::make('credit_authorization_path')
                    ->label('Upload Credit Authorization Document')
                    ->helperText('Required for credit sales. Attach the signed authorization as an image or PDF.')
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->maxSize(5120)
                    ->disk('s3')
                    ->directory('receipts/credit-authorizations')
                    ->visibility('private')
                    ->storeFileNamesIn('credit_authorization_original_name')
                    ->dehydrated(fn (Get $get): bool => (bool) $get('is_credit'))
                    ->required(fn (Get $get) => (bool) $get('is_credit'))
                    ->visible(fn (Get $get) => (bool) $get('is_credit'))
                    ->columnSpanFull(),

                TextInput::make('total_value')
                    ->label('Total Value (₦)')
                    ->numeric()
                    ->prefix('₦')
                    ->readOnly()
                    ->default(0)
                    ->columnSpanFull(),
            ]);
    }

    private static function packagingPluralLabel(Get $get): string
    {
        $productName = $get('product_name');
        $grammage = (int) ($get('grammage') ?? 0);
        $productType = $productName ? ProductType::where('name', $productName)->first() : null;

        return ProductType::packagingLabel($productType, $grammage).'s';
    }

    private static function getCartonQuantity(Get $get): int
    {
        $productName = $get('product_name');
        $grammage = (int) ($get('grammage') ?? 0);

        if (! $productName || $grammage <= 0) {
            return 1;
        }

        return ProductType::where('name', $productName)->first()?->cartonQuantityFor($grammage) ?? 1;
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
            'price_tier' => $get('../../price_tier') ?? PriceTier::Retail->value,
        ]);

        $set('line_total', $lineTotal);
        self::recalculateTotalPrice($set, $get);
    }

    private static function recalculateTotalPrice(Set $set, Get $get): void
    {
        $tier = $get('../../price_tier') ?? PriceTier::Retail->value;
        $products = collect($get('../../products') ?? [])
            ->map(function ($product) use ($tier) {
                if (is_array($product)) {
                    $product['price_tier'] = $product['price_tier'] ?? $tier;
                }

                return $product;
            })
            ->all();

        $total = ProductLinePricing::total($products);
        $set('../../total_value', $total);
    }

    private static function applyTierToProducts(Set $set, Get $get, mixed $state): void
    {
        $tier = PriceTier::resolve($state);

        $products = $get('products') ?? [];
        $updated = [];

        foreach ($products as $key => $line) {
            if (! is_array($line)) {
                continue;
            }

            $line['price_tier'] = $tier->value;

            $productType = ProductType::where('name', $line['product_name'] ?? null)->first();
            $grammage = (int) ($line['grammage'] ?? 0);

            if ($productType && $grammage > 0) {
                $piece = PriceResolver::unitPrice($productType, $grammage, null, $tier);

                if ($piece !== null) {
                    $line['price'] = $piece;
                    $set("products.{$key}.price", $piece);
                }

                $carton = PriceResolver::cartonPrice($productType, $grammage, null, $tier);
                $line['carton_price'] = $carton;
                $set("products.{$key}.carton_price", $carton);
            }

            $updated[$key] = $line;
        }

        $set('total_value', ProductLinePricing::total($updated));
    }
}
