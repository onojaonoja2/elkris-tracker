<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\Setting;
use App\Models\User;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\OrderAssignmentService;
use App\Services\OrderDeletionService;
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

                Repeater::make('products')
                    ->relationship()
                    ->schema([
                        Select::make('product_name')
                            ->options(fn () => ProductTypeOptions::forAgentsByName())
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get): void {
                                $set('grammage', null);
                                $pt = ProductType::where('name', $get('product_name'))->first();
                                $set('product_type_id', $pt?->id);
                            }),
                        TextInput::make('product_type_id')
                            ->hidden()
                            ->dehydrated(),
                        Select::make('grammage')
                            ->label('Grammage (g)')
                            ->options(fn (Get $get): array => ProductTypeOptions::grammagesForAgents($get('product_name')))
                            ->rules([fn (Get $get): ProductGrammageVisibleToAgents => new ProductGrammageVisibleToAgents($get('product_name'))])
                            ->required(),
                        TextInput::make('quantity')
                            ->numeric()
                            ->required()
                            ->default(1)
                            ->minValue(1)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateLineTotal($set, $get)),
                        TextInput::make('price')
                            ->label('Unit Price (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->required()
                            ->minValue(0.01)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateLineTotal($set, $get)),
                        Select::make('promotion_type')
                            ->label('Promotion')
                            ->options([
                                'buy_2_get_1_free' => 'Buy 2 Get 1 Free',
                                'buy_3_get_1_free' => 'Buy 3 Get 1 Free',
                            ])
                            ->nullable()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, Get $get) => self::recalculateLineTotal($set, $get)),
                        TextInput::make('free_quantity')
                            ->label('Free Qty')
                            ->numeric()
                            ->readOnly()
                            ->default(0),
                        TextInput::make('line_total')
                            ->label('Line Total (₦)')
                            ->numeric()
                            ->prefix('₦')
                            ->readOnly()
                            ->dehydrated(false)
                            ->default(0),
                    ])
                    ->columns(7)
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
                    ->visible(fn (): bool => auth()->user()?->hasRole('admin') ?? false)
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

    private static function recalculateLineTotal(Set $set, Get $get): void
    {
        $quantity = (float) ($get('quantity') ?? 1);
        $price = (float) ($get('price') ?? 0);
        $promotionType = $get('promotion_type');

        // Calculate free quantity for promotion
        $freeQty = 0;
        if ($promotionType === 'buy_2_get_1_free' && $quantity >= 2) {
            $freeQty = floor($quantity / 2);
        } elseif ($promotionType === 'buy_3_get_1_free' && $quantity >= 3) {
            $freeQty = floor($quantity / 3);
        }
        $set('free_quantity', $freeQty);

        // Line total is only for paid items
        $set('line_total', $quantity * $price);
        self::recalculateTotalPrice($set, $get);
    }

    private static function recalculateTotalPrice(Set $set, Get $get): void
    {
        $products = $get('../../products');
        $isItemContext = is_array($products);

        if (! $isItemContext) {
            $products = $get('products') ?? [];
        }

        $newTotal = 0;
        foreach ($products as $product) {
            $qty = (float) ($product['quantity'] ?? 1);
            $price = (float) ($product['price'] ?? 0);
            $newTotal += $qty * $price;
        }

        if ($isItemContext) {
            $set('../../total_price', $newTotal);
        } else {
            $set('total_price', $newTotal);
        }
    }
}
