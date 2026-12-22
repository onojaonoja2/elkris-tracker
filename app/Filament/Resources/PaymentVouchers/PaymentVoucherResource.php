<?php

namespace App\Filament\Resources\PaymentVouchers;

use App\Enums\VoucherStatus;
use App\Enums\VoucherType;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\PaymentVouchers\Pages\CreatePaymentVoucher;
use App\Filament\Resources\PaymentVouchers\Pages\EditPaymentVoucher;
use App\Filament\Resources\PaymentVouchers\Pages\ListPaymentVouchers;
use App\Filament\Resources\PaymentVouchers\Pages\ViewPaymentVoucher;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Services\FinanceDocumentExporter;
use App\Services\FinanceDocumentService;
use App\Support\FinanceDocumentReviewActions;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class PaymentVoucherResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = PaymentVoucher::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $navigationLabel = 'Payment Vouchers';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 104;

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
                ->options(VoucherType::class)
                ->default(VoucherType::Receipt->value)
                ->required()
                ->live(),
            DatePicker::make('voucher_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            Select::make('customer_id')
                ->label('Customer')
                ->options(fn (): array => Customer::query()->orderBy('customer_name')->pluck('customer_name', 'id')->all())
                ->searchable()
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === VoucherType::Receipt->value),
            TextInput::make('party_name')
                ->label('Payee / Source')
                ->maxLength(255)
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === VoucherType::Payment->value)
                ->required(fn (Get $get): bool => self::typeValue($get('type')) === VoucherType::Payment->value),
            TextInput::make('amount')
                ->label('Gross Amount')
                ->numeric()
                ->prefix('₦')
                ->minValue(0.01)
                ->required(),
            TextInput::make('wht_base')
                ->label('WHT Base (excl. VAT)')
                ->numeric()
                ->prefix('₦')
                ->minValue(0)
                ->helperText('Leave blank to use the gross amount.')
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === VoucherType::Payment->value),
            TextInput::make('wht_rate')
                ->label('WHT Rate (%)')
                ->numeric()
                ->default(0)
                ->minValue(0)
                ->maxValue(100)
                ->helperText('Deducted from the WHT base and posted to WHT payable.')
                ->visible(fn (Get $get): bool => self::typeValue($get('type')) === VoucherType::Payment->value),
            Select::make('bank_account_id')
                ->label('Bank / Cash Account')
                ->options(fn (): array => Account::query()
                    ->active()
                    ->where('is_cash', true)
                    ->orderBy('code')
                    ->get()
                    ->mapWithKeys(fn (Account $account): array => [
                        $account->id => "{$account->code} - {$account->name}",
                    ])
                    ->all())
                ->required(),
            Select::make('payment_method')
                ->options([
                    'bank_transfer' => 'Bank Transfer',
                    'cash' => 'Cash',
                    'cheque' => 'Cheque',
                    'pos' => 'POS',
                    'mobile_money' => 'Mobile Money',
                ])
                ->default('bank_transfer'),
            TextInput::make('reference')
                ->maxLength(255),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('allocations')
                ->label('Allocate to Invoices')
                ->schema([
                    Select::make('invoice_id')
                        ->label('Invoice')
                        ->options(fn (): array => Invoice::query()
                            ->open()
                            ->orderByDesc('invoice_date')
                            ->pluck('number', 'id')
                            ->all())
                        ->searchable(),
                    TextInput::make('amount')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0.01),
                ])
                ->columns(2)
                ->defaultItems(0)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payment Voucher')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('type')->badge(),
                    TextEntry::make('status')
                        ->badge()
                        ->state(fn (PaymentVoucher $record): string => $record->approvalStatusLabel())
                        ->color(fn (PaymentVoucher $record): string => $record->approvalStatusColor()),
                    TextEntry::make('poster.name')
                        ->label('Approved / Posted By')
                        ->placeholder('-'),
                    TextEntry::make('voucher_date')->date('d/m/Y'),
                    TextEntry::make('party_name')->label('Party')->placeholder('—'),
                    TextEntry::make('amount')->label('Gross Amount')->money('NGN'),
                    TextEntry::make('wht_base')->label('WHT Base')->money('NGN')->placeholder('-'),
                    TextEntry::make('wht_amount')->label('WHT Withheld')->money('NGN'),
                    TextEntry::make('payment_method')->placeholder('-'),
                    TextEntry::make('reference')->placeholder('—'),
                    TextEntry::make('bankAccount.name')->label('Bank Account')->placeholder('—'),
                    TextEntry::make('flag_status')
                        ->label('Flag')
                        ->badge()
                        ->state(fn (PaymentVoucher $record): string => $record->isFlagged()
                            ? 'Flagged'
                            : ($record->flag_resolved_at ? 'Resolved' : '—'))
                        ->color(fn (PaymentVoucher $record): string => $record->isFlagged()
                            ? 'danger'
                            : ($record->flag_resolved_at ? 'success' : 'gray')),
                    TextEntry::make('flag_reason')->label('Flag Reason')->placeholder('—'),
                    TextEntry::make('flaggedBy.name')->label('Flagged By')->placeholder('—'),
                    TextEntry::make('flag_resolution_notes')->label('Resolution Notes')->placeholder('—'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('allocations')
                ->schema([
                    TextEntry::make('invoice.number')->label('Invoice')->placeholder('—'),
                    TextEntry::make('amount')->money('NGN'),
                ])
                ->columns(2)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('type')->badge()->sortable(),
                TextColumn::make('voucher_date')->date('d/m/Y')->sortable(),
                TextColumn::make('party_name')->label('Party')->placeholder('—')->searchable(),
                TextColumn::make('amount')->label('Gross Amount')->money('NGN')->sortable(),
                TextColumn::make('wht_amount')->label('WHT')->money('NGN')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('bankAccount.name')->label('Bank Account')->placeholder('-')->toggleable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (PaymentVoucher $record): string => $record->approvalStatusLabel())
                    ->color(fn (PaymentVoucher $record): string => $record->approvalStatusColor())
                    ->sortable(),
                TextColumn::make('flag_status')
                    ->label('Flag')
                    ->badge()
                    ->state(fn (PaymentVoucher $record): string => $record->isFlagged()
                        ? 'Flagged'
                        : ($record->flag_resolved_at ? 'Resolved' : '—'))
                    ->color(fn (PaymentVoucher $record): string => $record->isFlagged()
                        ? 'danger'
                        : ($record->flag_resolved_at ? 'success' : 'gray'))
                    ->toggleable(),
                TextColumn::make('poster.name')
                    ->label('Posted By')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('voucher_date', 'desc')
            ->filters([
                Filter::make('pending_approval')
                    ->label('Drafts')
                    ->query(fn (Builder $query): Builder => $query->pendingApproval()),
                Filter::make('flagged')
                    ->label('Flagged for Review')
                    ->query(fn (Builder $query): Builder => $query->flagged()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (PaymentVoucher $record): bool => $record->isDraft()),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->action(fn (PaymentVoucher $record) => FinanceDocumentExporter::voucher($record)),
                FinanceDocumentReviewActions::flag(),
                FinanceDocumentReviewActions::resolve(),
                Action::make('approve')
                    ->label('Post')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PaymentVoucher $record): bool => $record->status === VoucherStatus::Draft
                        && (auth()->user()?->isFinanceViewer() ?? false))
                    ->requiresConfirmation()
                    ->action(function (PaymentVoucher $record): void {
                        try {
                            FinanceDocumentService::approve($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Voucher could not be posted')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Voucher posted')->send();
                    }),
            ]);
    }

    private static function typeValue(mixed $value): ?string
    {
        return $value instanceof VoucherType ? $value->value : (is_string($value) ? $value : null);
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
        return $record->status === VoucherStatus::Draft && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPaymentVouchers::route('/'),
            'create' => CreatePaymentVoucher::route('/create'),
            'edit' => EditPaymentVoucher::route('/{record}/edit'),
            'view' => ViewPaymentVoucher::route('/{record}'),
        ];
    }
}
