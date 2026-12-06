<?php

namespace App\Filament\Resources\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\GoodsReceiptNotes\GoodsReceiptNoteResource;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\Warehouse;
use App\Services\FinanceDocumentExporter;
use App\Services\PurchaseOrderService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PurchaseOrderResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static ?string $navigationLabel = 'Purchase Orders';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 112;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'procurement_officer',
        'warehouse_manager',
        'supervisor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('supplier_id')
                ->label('Supplier')
                ->relationship('supplier', 'name')
                ->searchable()
                ->preload()
                ->required(),
            Select::make('purchase_requisition_id')
                ->label('Source Requisition')
                ->options(fn (): array => PurchaseRequisition::query()
                    ->where('status', 'approved')
                    ->orderByDesc('request_date')
                    ->pluck('number', 'id')
                    ->all())
                ->searchable()
                ->nullable(),
            Select::make('warehouse_id')
                ->label('Destination Warehouse')
                ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable(),
            DatePicker::make('order_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            DatePicker::make('expected_delivery_date')
                ->native(false)
                ->displayFormat('d/m/Y'),
            Select::make('currency')
                ->options(['NGN' => 'NGN'])
                ->default('NGN'),
            TextInput::make('payment_terms')
                ->maxLength(255),
            TextInput::make('delivery_terms')
                ->maxLength(255),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Order Items')
                ->schema([
                    Select::make('product_type_id')
                        ->label('Product')
                        ->options(fn (): array => ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                    TextInput::make('description')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('grammage')
                        ->numeric()
                        ->integer()
                        ->minValue(0),
                    TextInput::make('quantity_ordered')
                        ->label('Quantity')
                        ->numeric()
                        ->default(1)
                        ->minValue(0.01)
                        ->required(),
                    TextInput::make('unit_price')
                        ->label('Unit Price')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->required(),
                    TextInput::make('tax_rate')
                        ->label('Tax Rate (%)')
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->maxValue(100),
                ])
                ->columns(3)
                ->defaultItems(1)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Purchase Order')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('supplier.name')->label('Supplier'),
                    TextEntry::make('requisition.number')->label('Requisition')->placeholder('—'),
                    TextEntry::make('warehouse.name')->label('Warehouse')->placeholder('—'),
                    TextEntry::make('order_date')->date('d/m/Y'),
                    TextEntry::make('expected_delivery_date')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('subtotal')->money('NGN'),
                    TextEntry::make('tax_total')->money('NGN'),
                    TextEntry::make('total')->money('NGN'),
                    TextEntry::make('payment_terms')->placeholder('—'),
                    TextEntry::make('delivery_terms')->placeholder('—'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('items')
                ->schema([
                    TextEntry::make('description'),
                    TextEntry::make('grammage')->placeholder('—'),
                    TextEntry::make('quantity_ordered')->label('Ordered'),
                    TextEntry::make('quantity_received')->label('Received'),
                    TextEntry::make('unit_price')->money('NGN'),
                    TextEntry::make('line_total')->money('NGN'),
                ])
                ->columns(6)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->searchable()->sortable(),
                TextColumn::make('order_date')->date('d/m/Y')->sortable(),
                TextColumn::make('expected_delivery_date')->date('d/m/Y')->placeholder('—')->toggleable(),
                TextColumn::make('total')->money('NGN')->sortable(),
                TextColumn::make('status')->badge()->sortable(),
            ])
            ->defaultSort('order_date', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->visible(fn (PurchaseOrder $record): bool => $record->isDraft()
                    && (auth()->user()?->isProcurementCreator() ?? false)),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->action(fn (PurchaseOrder $record) => FinanceDocumentExporter::purchaseOrder($record)),
                Action::make('submit')
                    ->label('Submit')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('info')
                    ->visible(fn (PurchaseOrder $record): bool => $record->isDraft()
                        && ((auth()->user()?->isProcurementCreator() ?? false)
                            || (auth()->user()?->isProcurementApprover() ?? false)))
                    ->requiresConfirmation()
                    ->action(fn (PurchaseOrder $record) => self::runAction(
                        fn () => PurchaseOrderService::submit($record, auth()->user()),
                        'Purchase order submitted',
                    )),
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PurchaseOrder $record): bool => $record->isPendingApproval()
                        && (auth()->user()?->isProcurementApprover() ?? false))
                    ->requiresConfirmation()
                    ->action(fn (PurchaseOrder $record) => self::runAction(
                        fn () => PurchaseOrderService::approve($record, auth()->user()),
                        'Purchase order approved',
                    )),
                Action::make('reject')
                    ->label('Reject')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (PurchaseOrder $record): bool => $record->isPendingApproval()
                        && (auth()->user()?->isProcurementApprover() ?? false))
                    ->form([Textarea::make('reason')->required()])
                    ->action(fn (PurchaseOrder $record, array $data) => self::runAction(
                        fn () => PurchaseOrderService::reject($record, auth()->user(), $data['reason']),
                        'Purchase order rejected',
                    )),
                Action::make('send')
                    ->label('Send to Supplier')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('primary')
                    ->visible(fn (PurchaseOrder $record): bool => $record->status === PurchaseOrderStatus::Approved
                        && (auth()->user()?->isProcurementCreator() ?? false))
                    ->requiresConfirmation()
                    ->action(fn (PurchaseOrder $record) => self::runAction(
                        fn () => PurchaseOrderService::send($record, auth()->user()),
                        'Purchase order marked as sent',
                    )),
                Action::make('receive')
                    ->label('Record GRN')
                    ->icon('heroicon-o-inbox-arrow-down')
                    ->color('success')
                    ->visible(fn (PurchaseOrder $record): bool => $record->canReceive()
                        && (auth()->user()?->canCreateGoodsReceipts() ?? false))
                    ->url(fn (PurchaseOrder $record): string => GoodsReceiptNoteResource::getUrl('create', [
                        'purchase_order_id' => $record->id,
                    ])),
                Action::make('close')
                    ->label('Close')
                    ->icon('heroicon-o-lock-closed')
                    ->color('warning')
                    ->visible(fn (PurchaseOrder $record): bool => in_array($record->status, [
                        PurchaseOrderStatus::Received,
                        PurchaseOrderStatus::PartiallyReceived,
                    ], true) && (auth()->user()?->isProcurementManager() ?? false))
                    ->requiresConfirmation()
                    ->action(fn (PurchaseOrder $record) => self::runAction(
                        fn () => PurchaseOrderService::close($record, auth()->user()),
                        'Purchase order closed',
                    )),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-x-mark')
                    ->color('danger')
                    ->visible(fn (PurchaseOrder $record): bool => ! in_array($record->status, [
                        PurchaseOrderStatus::Cancelled,
                        PurchaseOrderStatus::Closed,
                        PurchaseOrderStatus::Received,
                    ], true) && (auth()->user()?->isProcurementManager() ?? false))
                    ->form([Textarea::make('reason')->required()])
                    ->action(fn (PurchaseOrder $record, array $data) => self::runAction(
                        fn () => PurchaseOrderService::cancel($record, auth()->user()),
                        'Purchase order cancelled',
                    )),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isProcurementCreator() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record->isDraft() && (auth()->user()?->isProcurementCreator() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
            'view' => ViewPurchaseOrder::route('/{record}'),
        ];
    }

    private static function runAction(callable $callback, string $title): void
    {
        try {
            $callback();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Action failed')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();

            return;
        }

        Notification::make()->success()->title($title)->send();
    }
}
