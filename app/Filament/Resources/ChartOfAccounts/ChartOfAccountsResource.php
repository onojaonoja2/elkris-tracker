<?php

namespace App\Filament\Resources\ChartOfAccounts;

use App\Enums\AccountType;
use App\Enums\CashFlowCategory;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\ChartOfAccounts\Pages\CreateAccount;
use App\Filament\Resources\ChartOfAccounts\Pages\EditAccount;
use App\Filament\Resources\ChartOfAccounts\Pages\ListAccounts;
use App\Models\Account;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ChartOfAccountsResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static ?string $navigationLabel = 'Chart of Accounts';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 100;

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
            TextInput::make('code')
                ->label('Account Code')
                ->required()
                ->maxLength(20)
                ->unique(ignoreRecord: true),
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            Select::make('type')
                ->options(AccountType::class)
                ->required(),
            Select::make('parent_id')
                ->label('Parent Account')
                ->relationship('parent', 'name')
                ->searchable()
                ->preload()
                ->nullable(),
            Toggle::make('is_active')
                ->label('Active')
                ->default(true),
            Toggle::make('is_cash')
                ->label('Cash / Bank Account')
                ->helperText('Cash and bank accounts are used for cash-flow reporting and bank reconciliation.'),
            Select::make('cash_flow_category')
                ->label('Cash Flow Category')
                ->options(CashFlowCategory::class)
                ->nullable()
                ->helperText('Used to classify balance-sheet movements in the cash flow statement.'),
            Textarea::make('description')
                ->rows(3)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label('Code')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('type')
                    ->badge()
                    ->sortable(),
                TextColumn::make('parent.name')
                    ->label('Parent')
                    ->placeholder('—')
                    ->toggleable(),
                IconColumn::make('is_cash')
                    ->label('Cash')
                    ->boolean()
                    ->toggleable(),
                TextColumn::make('cash_flow_category')
                    ->label('Cash Flow')
                    ->badge()
                    ->placeholder('—')
                    ->toggleable(),
                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->defaultSort('code')
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Account $record): bool => ! $record->is_system),
            ])
            ->headerActions([]);
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->canAccessFinance() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->canManageFinanceMasterData() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()?->canManageFinanceMasterData() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return (auth()->user()?->hasAnyRole(['admin', 'general_manager', 'manager']) ?? false)
            && ! $record->is_system;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccounts::route('/'),
            'create' => CreateAccount::route('/create'),
            'edit' => EditAccount::route('/{record}/edit'),
        ];
    }
}
