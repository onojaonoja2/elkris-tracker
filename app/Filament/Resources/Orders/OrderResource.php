<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\Orders\Pages\ManageOrders;
use App\Filament\Traits\HasViewModal;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ProductType;
use App\Models\User;
use App\Rules\ProductGrammageVisibleToAgents;
use App\Services\OrderAssignmentService;
use App\Services\OrderDeletionService;
use App\Support\ProductTypeOptions;
use BackedEnum;
use Carbon\Carbon;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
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

    protected static array $navigationRoles = ['admin', 'manager', 'general_manager', 'sales', 'rep', 'lead', 'accountant', 'general_accountant'];

    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?string $navigationLabel = 'Orders';

    public static function canViewAny(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'sales', 'rep', 'lead', 'manager', 'accountant', 'general_accountant']);
    }

    public static function canCreate(): bool
    {
        return ! auth()->user()->hasAnyRole(['accountant', 'general_accountant']);
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->hasRole('admin') ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return self::canDeleteAny();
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
                Section::make('Order Items')
                    ->schema([
                        Repeater::make('products')
                            ->relationship()
                            ->schema([
                                Select::make('product_name')
                                    ->label('Product')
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
                                    ->label('Weight (g)')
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
                            ->reorderable(false),
                    ])
                    ->columns(1),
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
        return $record->hasPaymentProof()
            && auth()->user()->hasAnyRole(['admin', 'sales', 'rep', 'lead']);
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

    private static function recalculateLineTotal(Set $set, Get $get): void
    {
        $quantity = (float) ($get('quantity') ?? 1);
        $price = (float) ($get('price') ?? 0);
        $promotionType = $get('promotion_type');

        $freeQty = 0;
        if ($promotionType === 'buy_2_get_1_free' && $quantity >= 2) {
            $freeQty = floor($quantity / 2);
        } elseif ($promotionType === 'buy_3_get_1_free' && $quantity >= 3) {
            $freeQty = floor($quantity / 3);
        }
        $set('free_quantity', $freeQty);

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
                TextColumn::make('total_price')
                    ->money('NGN'),
                TextColumn::make('payment_proof_status')
                    ->label('Payment Proof')
                    ->badge()
                    ->state(fn (Order $record): bool => $record->hasPaymentProof())
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Uploaded' : 'Missing')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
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
                    ->default([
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
        if (auth()->user()->hasAnyRole(['admin', 'sales', 'accountant', 'general_accountant'])) {
            return parent::getEloquentQuery();
        }

        // Reps/Leads see only theirs
        return parent::getEloquentQuery()->where('user_id', $user->id);
    }

    protected static function getViewRelations(): array
    {
        return [
            'products' => [
                'label' => 'Order Products',
                'columns' => ['product_name', 'grammage', 'quantity', 'price'],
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
