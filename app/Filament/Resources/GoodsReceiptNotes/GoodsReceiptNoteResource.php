<?php

namespace App\Filament\Resources\GoodsReceiptNotes;

use App\Enums\StockBatchStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\GoodsReceiptNotes\Pages\CreateGoodsReceiptNote;
use App\Filament\Resources\GoodsReceiptNotes\Pages\ListGoodsReceiptNotes;
use App\Filament\Resources\GoodsReceiptNotes\Pages\ViewGoodsReceiptNote;
use App\Models\GoodsReceiptNote;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\Warehouse;
use App\Services\FinanceDocumentExporter;
use App\Services\GoodsReceiptService;
use BackedEnum;
use Filament\Actions\Action;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class GoodsReceiptNoteResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = GoodsReceiptNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static ?string $navigationLabel = 'Goods Received Notes';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 113;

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
            Select::make('purchase_order_id')
                ->label('Purchase Order')
                ->options(fn (): array => PurchaseOrder::query()
                    ->open()
                    ->with('supplier')
                    ->orderByDesc('order_date')
                    ->get()
                    ->mapWithKeys(fn (PurchaseOrder $order): array => [
                        $order->id => "{$order->number} · {$order->supplier?->name}",
                    ])
                    ->all())
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(function (mixed $state, Set $set): void {
                    $order = PurchaseOrder::query()->with('items')->find($state);

                    if (! $order) {
                        return;
                    }

                    $set('warehouse_id', $order->warehouse_id);
                    $set('items', $order->items->map(fn ($item): array => [
                        'purchase_order_item_id' => $item->id,
                        'product_type_id' => $item->product_type_id,
                        'description' => $item->description,
                        'grammage' => $item->grammage,
                        'quantity_received' => (float) $item->remainingQuantity(),
                        'quantity_rejected' => 0,
                        'unit_cost' => (float) $item->unit_price,
                        'batch_number' => null,
                        'manufacturing_date' => null,
                        'expiry_date' => null,
                        'batch_status' => StockBatchStatus::Available->value,
                    ])->all());
                }),
            Select::make('warehouse_id')
                ->label('Receiving Warehouse')
                ->options(fn (): array => Warehouse::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required(),
            DatePicker::make('received_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('items')
                ->label('Received Items')
                ->schema([
                    Select::make('purchase_order_item_id')
                        ->label('PO Line')
                        ->options(fn (Get $get): array => PurchaseOrder::query()
                            ->with('items')
                            ->find($get('../../purchase_order_id'))
                            ?->items
                            ->mapWithKeys(fn ($item): array => [$item->id => $item->description])
                            ->all() ?? [])
                        ->required(),
                    Select::make('product_type_id')
                        ->label('Product')
                        ->options(fn (): array => ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->required(),
                    TextInput::make('description')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('grammage')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->required(),
                    TextInput::make('quantity_received')
                        ->label('Qty Received')
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->required(),
                    TextInput::make('quantity_rejected')
                        ->label('Qty Rejected')
                        ->numeric()
                        ->default(0)
                        ->minValue(0),
                    TextInput::make('unit_cost')
                        ->label('Unit Cost')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->required(),
                    TextInput::make('batch_number')
                        ->label('Batch / Lot No.')
                        ->maxLength(100),
                    DatePicker::make('manufacturing_date')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    DatePicker::make('expiry_date')
                        ->native(false)
                        ->displayFormat('d/m/Y'),
                    Select::make('batch_status')
                        ->label('Batch Status')
                        ->options(StockBatchStatus::class)
                        ->default(StockBatchStatus::Available->value)
                        ->required(),
                ])
                ->columns(4)
                ->defaultItems(0)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Goods Receipt')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('purchaseOrder.number')->label('Purchase Order'),
                    TextEntry::make('supplier.name')->label('Supplier'),
                    TextEntry::make('warehouse.name')->label('Warehouse'),
                    TextEntry::make('received_date')->date('d/m/Y'),
                    TextEntry::make('receiver.name')->label('Received By')->placeholder('—'),
                    TextEntry::make('journalEntry.reference')->label('Journal Entry')->placeholder('—'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('items')
                ->schema([
                    TextEntry::make('description'),
                    TextEntry::make('batch_number')->label('Batch')->placeholder('—'),
                    TextEntry::make('quantity_received')->label('Received'),
                    TextEntry::make('quantity_rejected')->label('Rejected'),
                    TextEntry::make('unit_cost')->money('NGN'),
                    TextEntry::make('expiry_date')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('batch_status')->badge(),
                ])
                ->columns(7)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('purchaseOrder.number')->label('Purchase Order')->searchable()->sortable(),
                TextColumn::make('supplier.name')->label('Supplier')->toggleable(),
                TextColumn::make('warehouse.name')->label('Warehouse')->toggleable(),
                TextColumn::make('received_date')->date('d/m/Y')->sortable(),
                TextColumn::make('items_sum_quantity_received')
                    ->label('Units Received')
                    ->sum('items', 'quantity_received'),
                TextColumn::make('status')->badge()->sortable(),
            ])
            ->defaultSort('received_date', 'desc')
            ->recordActions([
                ViewAction::make(),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->action(fn (GoodsReceiptNote $record) => FinanceDocumentExporter::goodsReceiptNote($record)),
                Action::make('post')
                    ->label('Post Receipt')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (GoodsReceiptNote $record): bool => $record->isDraft()
                        && (auth()->user()?->isProcurementReceiver() ?? false))
                    ->requiresConfirmation()
                    ->modalDescription('Posting increases warehouse stock, creates batches and accrues the receipt in the ledger.')
                    ->action(function (GoodsReceiptNote $record): void {
                        try {
                            GoodsReceiptService::post($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Receipt could not be posted')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Goods receipt posted')->send();
                    }),
            ]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isProcurementViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->canCreateGoodsReceipts() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record->isDraft() && (auth()->user()?->canCreateGoodsReceipts() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGoodsReceiptNotes::route('/'),
            'create' => CreateGoodsReceiptNote::route('/create'),
            'view' => ViewGoodsReceiptNote::route('/{record}'),
        ];
    }
}
