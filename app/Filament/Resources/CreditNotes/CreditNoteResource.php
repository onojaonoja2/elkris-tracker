<?php

namespace App\Filament\Resources\CreditNotes;

use App\Enums\AccountType;
use App\Enums\DocumentStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\CreditNotes\Pages\CreateCreditNote;
use App\Filament\Resources\CreditNotes\Pages\EditCreditNote;
use App\Filament\Resources\CreditNotes\Pages\ListCreditNotes;
use App\Filament\Resources\CreditNotes\Pages\ViewCreditNote;
use App\Models\Account;
use App\Models\CreditNote;
use App\Services\FinanceDocumentExporter;
use App\Services\FinanceDocumentService;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreditNoteResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = CreditNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptRefund;

    protected static ?string $navigationLabel = 'Credit Notes';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 103;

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
            Select::make('customer_id')
                ->label('Customer')
                ->relationship('customer', 'customer_name')
                ->searchable()
                ->preload()
                ->required(),
            Select::make('invoice_id')
                ->label('Original Invoice')
                ->relationship('invoice', 'number')
                ->searchable()
                ->preload()
                ->nullable(),
            DatePicker::make('credit_note_date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            Textarea::make('reason')
                ->required()
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('lines')
                ->label('Credit Note Lines')
                ->schema([
                    TextInput::make('description')
                        ->required()
                        ->maxLength(255),
                    Select::make('account_id')
                        ->label('Revenue Account')
                        ->options(fn (): array => Account::query()
                            ->active()
                            ->where('type', AccountType::Income->value)
                            ->orderBy('code')
                            ->get()
                            ->mapWithKeys(fn (Account $account): array => [
                                $account->id => "{$account->code} - {$account->name}",
                            ])
                            ->all())
                        ->searchable(),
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
                    TextInput::make('tax_rate')
                        ->label('Tax Rate (%)')
                        ->numeric()
                        ->default(0)
                        ->minValue(0)
                        ->maxValue(100),
                ])
                ->columns(5)
                ->defaultItems(1)
                ->minItems(1)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Credit Note')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('status')
                        ->badge()
                        ->state(fn (CreditNote $record): string => $record->approvalStatusLabel())
                        ->color(fn (CreditNote $record): string => $record->approvalStatusColor()),
                    TextEntry::make('poster.name')
                        ->label('Approved / Posted By')
                        ->placeholder('-'),
                    TextEntry::make('customer.customer_name')->label('Customer'),
                    TextEntry::make('invoice.number')->label('Invoice')->placeholder('—'),
                    TextEntry::make('credit_note_date')->date('d/m/Y'),
                    TextEntry::make('subtotal')->money('NGN'),
                    TextEntry::make('tax_total')->money('NGN'),
                    TextEntry::make('total')->money('NGN'),
                    TextEntry::make('reason')->columnSpanFull(),
                ])
                ->columns(3),
            RepeatableEntry::make('lines')
                ->schema([
                    TextEntry::make('description'),
                    TextEntry::make('quantity'),
                    TextEntry::make('unit_price')->money('NGN'),
                    TextEntry::make('tax_amount')->money('NGN'),
                    TextEntry::make('line_total')->money('NGN'),
                ])
                ->columns(5)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('number')->searchable()->sortable(),
                TextColumn::make('customer.customer_name')->label('Customer')->searchable(),
                TextColumn::make('invoice.number')->label('Invoice')->placeholder('—')->toggleable(),
                TextColumn::make('credit_note_date')->date('d/m/Y')->sortable(),
                TextColumn::make('total')->money('NGN')->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (CreditNote $record): string => $record->approvalStatusLabel())
                    ->color(fn (CreditNote $record): string => $record->approvalStatusColor())
                    ->sortable(),
                TextColumn::make('poster.name')
                    ->label('Approved / Posted By')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('credit_note_date', 'desc')
            ->filters([
                Filter::make('pending_approval')
                    ->label('Pending Approval')
                    ->query(fn (Builder $query): Builder => $query->pendingApproval()),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (CreditNote $record): bool => $record->isDraft()),
                Action::make('pdf')
                    ->label('PDF')
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('gray')
                    ->action(fn (CreditNote $record) => FinanceDocumentExporter::creditNote($record)),
                Action::make('approve')
                    ->label('Approve & Post')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (CreditNote $record): bool => $record->status === DocumentStatus::Draft
                        && (auth()->user()?->canApproveFinanceDocuments() ?? false))
                    ->requiresConfirmation()
                    ->action(function (CreditNote $record): void {
                        try {
                            FinanceDocumentService::approve($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Credit note could not be approved')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Credit note approved and posted')->send();
                    }),
            ]);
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
        return $record->status === DocumentStatus::Draft && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCreditNotes::route('/'),
            'create' => CreateCreditNote::route('/create'),
            'edit' => EditCreditNote::route('/{record}/edit'),
            'view' => ViewCreditNote::route('/{record}'),
        ];
    }
}
