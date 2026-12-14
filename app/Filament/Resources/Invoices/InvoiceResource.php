<?php

namespace App\Filament\Resources\Invoices;

use App\Enums\AccountType;
use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Models\Account;
use App\Models\GoodsReceiptNote;
use App\Models\Invoice;
use App\Models\ProductType;
use App\Models\PurchaseOrder;
use App\Models\State;
use App\Models\Supplier;
use App\Rules\ElevenDigitPhoneNumber;
use App\Services\FinanceDocumentExporter;
use App\Services\FinanceDocumentService;
use App\Services\InvoiceService;
use App\Services\SupplierInvoiceMatchingService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class InvoiceResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $navigationLabel = 'Invoices';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 102;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('type')
                ->options(InvoiceType::class)
                ->default(InvoiceType::Sales->value)
                ->required()
                ->live()
                ->disabledOn('edit'),
            Select::make('customer_id')
                ->label('Customer')
                ->relationship('customer', 'customer_name')
                ->searchable()
                ->preload()
                ->live()
                ->afterStateUpdated(function (Set $set, mixed $state): void {
                    if (filled($state)) {
                        $set('new_customer_name', null);
                        $set('new_customer_phone', null);
                        $set('new_customer_state_id', null);
                    }
                })
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Sales->value)
                ->required(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Sales->value
                    && blank($get('new_customer_name'))),
            TextInput::make('new_customer_name')
                ->label('Or New Customer Name')
                ->maxLength(255)
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Sales->value
                    && blank($get('customer_id')))
                ->required(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Sales->value
                    && blank($get('customer_id'))),
            TextInput::make('new_customer_phone')
                ->label('New Customer Phone')
                ->tel()
                ->maxLength(11)
                ->nullable()
                ->rule(new ElevenDigitPhoneNumber)
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Sales->value
                    && blank($get('customer_id'))),
            Select::make('new_customer_state_id')
                ->label('New Customer State')
                ->options(fn (): array => State::pluck('name', 'id')->all())
                ->searchable()
                ->exists('states', 'id')
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Sales->value
                    && blank($get('customer_id'))),
            Select::make('supplier_id')
                ->label('Supplier')
                ->options(fn (): array => Supplier::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value)
                ->required(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value),
            TextInput::make('vendor_name')
                ->label('Supplier Name (legacy / manual)')
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value)
                ->maxLength(255),
            TextInput::make('supplier_invoice_number')
                ->label('Supplier Invoice No.')
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value)
                ->maxLength(100),
            Select::make('purchase_order_id')
                ->label('Purchase Order')
                ->options(fn (): array => PurchaseOrder::query()
                    ->orderByDesc('order_date')
                    ->pluck('number', 'id')
                    ->all())
                ->searchable()
                ->live()
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value),
            Select::make('goods_receipt_note_id')
                ->label('Goods Receipt Note')
                ->options(fn (Get $get): array => GoodsReceiptNote::query()
                    ->where('status', 'posted')
                    ->when($get('purchase_order_id'), fn ($query, $orderId) => $query->where('purchase_order_id', $orderId))
                    ->orderByDesc('received_date')
                    ->pluck('number', 'id')
                    ->all())
                ->searchable()
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value),
            DatePicker::make('invoice_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            DatePicker::make('due_date')
                ->native(false)
                ->displayFormat('d/m/Y'),
            TextInput::make('wht_rate')
                ->label('WHT Rate (%)')
                ->numeric()
                ->default(0)
                ->minValue(0)
                ->maxValue(100)
                ->helperText('Withholding tax deducted when this purchase invoice is paid.')
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === InvoiceType::Purchase->value),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('lines')
                ->label('Invoice Lines')
                ->schema([
                    TextInput::make('description')
                        ->required()
                        ->maxLength(255),
                    Select::make('account_id')
                        ->label('Account')
                        ->options(fn (Get $get): array => Account::query()
                            ->active()
                            ->where('type', self::typeValue($get('../../type')) === InvoiceType::Purchase->value
                                ? AccountType::Expense->value
                                : AccountType::Income->value)
                            ->orderBy('code')
                            ->get()
                            ->mapWithKeys(fn (Account $account): array => [
                                $account->id => "{$account->code} - {$account->name}",
                            ])
                            ->all())
                        ->searchable(),
                    Select::make('product_type_id')
                        ->label('Product')
                        ->options(fn (): array => ProductType::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable()
                        ->nullable(),
                    TextInput::make('quantity')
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
                    TextInput::make('discount')
                        ->numeric()
                        ->prefix('₦')
                        ->default(0)
                        ->minValue(0),
                    TextInput::make('tax_rate')
                        ->label('Tax Rate (%)')
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->maxValue(100),
                ])
                ->columns(4)
                ->defaultItems(1)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Invoice')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('type')->badge(),
                    TextEntry::make('status')
                        ->badge()
                        ->state(fn (Invoice $record): string => $record->approvalStatusLabel())
                        ->color(fn (Invoice $record): string => $record->approvalStatusColor()),
                    TextEntry::make('poster.name')
                        ->label('Approved / Posted By')
                        ->placeholder('-'),
                    TextEntry::make('customer.customer_name')->label('Customer')->placeholder('—'),
                    TextEntry::make('supplier.name')->label('Supplier')->placeholder('—'),
                    TextEntry::make('vendor_name')->label('Supplier Name (legacy)')->placeholder('—'),
                    TextEntry::make('supplier_invoice_number')->label('Supplier Invoice No.')->placeholder('—'),
                    TextEntry::make('purchaseOrder.number')->label('Purchase Order')->placeholder('—'),
                    TextEntry::make('goodsReceiptNote.number')->label('Goods Receipt')->placeholder('—'),
                    TextEntry::make('match_status')->label('Matching')->badge(),
                    TextEntry::make('match_notes')->label('Matching Notes')->columnSpanFull()->placeholder('—'),
                    TextEntry::make('invoice_date')->date('d/m/Y'),
                    TextEntry::make('due_date')->date('d/m/Y')->placeholder('—'),
                    TextEntry::make('wht_rate')->label('WHT Rate (%)')->placeholder('-'),
                    TextEntry::make('wht_amount')->label('WHT')->money('NGN'),
                    TextEntry::make('total')->money('NGN'),
                    TextEntry::make('amount_paid')->money('NGN'),
                    TextEntry::make('amount_credited')->money('NGN'),
                    TextEntry::make('balance')->money('NGN'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('lines')
                ->schema([
                    TextEntry::make('description'),
                    TextEntry::make('quantity'),
                    TextEntry::make('unit_price')->money('NGN'),
                    TextEntry::make('discount')->money('NGN'),
                    TextEntry::make('tax_amount')->money('NGN'),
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
                TextColumn::make('number')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('customer.customer_name')
                    ->label('Customer')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('supplier.name')
                    ->label('Supplier')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('vendor_name')
                    ->label('Supplier Name')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('supplier_invoice_number')
                    ->label('Supplier Invoice')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('invoice_date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('due_date')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('wht_amount')
                    ->label('WHT')
                    ->money('NGN')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total')
                    ->money('NGN')
                    ->sortable(),
                TextColumn::make('balance')
                    ->money('NGN')
                    ->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (Invoice $record): string => $record->approvalStatusLabel())
                    ->color(fn (Invoice $record): string => $record->approvalStatusColor())
                    ->sortable(),
                TextColumn::make('match_status')
                    ->label('Matching')
                    ->badge()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('poster.name')
                    ->label('Approved / Posted By')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('invoice_date', 'desc')
            ->filters([
                Filter::make('pending_approval')
                    ->label('Pending Approval')
                    ->query(fn (Builder $query): Builder => $query->pendingApproval()),
            ])
            ->recordActions([
                ViewAction::make(),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->action(fn (Invoice $record) => FinanceDocumentExporter::invoice($record)),
                EditAction::make()
                    ->visible(fn (Invoice $record): bool => $record->isDraft()),
                Action::make('match')
                    ->label('Match')
                    ->icon('heroicon-o-link')
                    ->color('info')
                    ->visible(fn (Invoice $record): bool => $record->type === InvoiceType::Purchase && $record->purchase_order_id !== null)
                    ->requiresConfirmation()
                    ->action(function (Invoice $record): void {
                        $status = SupplierInvoiceMatchingService::match($record, auth()->user());

                        Notification::make()
                            ->{$status->value === 'matched' ? 'success' : 'warning'}()
                            ->title('Matching '.$status->getLabel())
                            ->body($record->fresh()->match_notes)
                            ->send();
                    }),
                Action::make('approve')
                    ->label('Approve & Post')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (Invoice $record): bool => $record->isDraft()
                        && (auth()->user()?->canApproveFinanceDocuments() ?? false))
                    ->requiresConfirmation()
                    ->action(function (Invoice $record): void {
                        try {
                            FinanceDocumentService::approve($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Invoice could not be approved')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Invoice approved and posted')->send();
                    }),
                Action::make('void')
                    ->label('Void')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (Invoice $record): bool => $record->journal_entry_id !== null
                        && $record->status !== InvoiceStatus::Void
                        && (auth()->user()?->hasAnyRole(['admin', 'manager', 'general_manager']) ?? false))
                    ->form([
                        Textarea::make('reason')->label('Void Reason')->required(),
                    ])
                    ->action(function (Invoice $record, array $data): void {
                        try {
                            InvoiceService::void($record, auth()->user(), $data['reason']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Invoice could not be voided')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Invoice voided')->send();
                    }),
                DeleteAction::make()
                    ->visible(fn (Invoice $record): bool => $record->isDraft()),
            ]);
    }

    private static function typeValue(mixed $value): ?string
    {
        return $value instanceof InvoiceType ? $value->value : (is_string($value) ? $value : null);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return $record->isDraft() && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return $record->isDraft() && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInvoices::route('/'),
            'create' => CreateInvoice::route('/create'),
            'edit' => EditInvoice::route('/{record}/edit'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}
