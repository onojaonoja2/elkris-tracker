<?php

namespace App\Filament\Resources\FixedAssets;

use App\Enums\DepreciationMethod;
use App\Enums\FixedAssetStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\FixedAssets\Pages\CreateFixedAsset;
use App\Filament\Resources\FixedAssets\Pages\EditFixedAsset;
use App\Filament\Resources\FixedAssets\Pages\ListFixedAssets;
use App\Filament\Resources\FixedAssets\Pages\ViewFixedAsset;
use App\Filament\Resources\FixedAssets\RelationManagers\DepreciationsRelationManager;
use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\FixedAssetService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class FixedAssetResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = FixedAsset::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $navigationLabel = 'Fixed Assets';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 127;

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
            Section::make('Asset Details')
                ->schema([
                    TextInput::make('code')
                        ->required()
                        ->maxLength(50)
                        ->default(fn (): string => 'FA-'.now()->format('Ym').'-'.strtoupper(substr(uniqid(), -4))),
                    TextInput::make('name')
                        ->required()
                        ->maxLength(255),
                    TextInput::make('category')
                        ->maxLength(100),
                    DatePicker::make('acquisition_date')
                        ->default(now())
                        ->native(false)
                        ->displayFormat('d/m/Y')
                        ->required(),
                    TextInput::make('cost')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->required(),
                    TextInput::make('residual_value')
                        ->label('Residual Value')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0)
                        ->default(0),
                    TextInput::make('useful_life_months')
                        ->label('Useful Life (months)')
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->default(60)
                        ->required(),
                    Select::make('depreciation_method')
                        ->options(DepreciationMethod::class)
                        ->default(DepreciationMethod::StraightLine->value)
                        ->required()
                        ->live(),
                    TextInput::make('depreciation_rate')
                        ->label('Annual Rate (%)')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(100)
                        ->visible(fn (Get $get): bool => $get('depreciation_method') === DepreciationMethod::ReducingBalance->value),
                    Select::make('status')
                        ->options(FixedAssetStatus::class)
                        ->default(FixedAssetStatus::Active->value)
                        ->required()
                        ->disabledOn('edit'),
                ])
                ->columns(3),
            Section::make('Assignment')
                ->schema([
                    TextInput::make('location')->maxLength(255),
                    TextInput::make('serial_number')->maxLength(255),
                    Select::make('custodian_id')
                        ->label('Custodian')
                        ->options(fn (): array => User::query()->orderBy('name')->pluck('name', 'id')->all())
                        ->searchable(),
                    Textarea::make('notes')
                        ->rows(2)
                        ->columnSpanFull(),
                ])
                ->columns(3),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Asset')
                ->schema([
                    TextEntry::make('code'),
                    TextEntry::make('name'),
                    TextEntry::make('category')->placeholder('-'),
                    TextEntry::make('status')->badge()->color(fn (FixedAssetStatus $state): string => $state->color()),
                    TextEntry::make('acquisition_date')->date('d/m/Y'),
                    TextEntry::make('cost')->money('NGN'),
                    TextEntry::make('residual_value')->money('NGN'),
                    TextEntry::make('accumulated_depreciation')->label('Accumulated Depreciation')->money('NGN'),
                    TextEntry::make('acquisitionJournalEntry.reference')->label('Acquisition Journal')->placeholder('Not posted'),
                    TextEntry::make('net_book_value')
                        ->label('Net Book Value')
                        ->state(fn (FixedAsset $record): float => $record->netBookValue())
                        ->money('NGN'),
                    TextEntry::make('monthly_depreciation')
                        ->label('Monthly Charge')
                        ->state(fn (FixedAsset $record): float => $record->monthlyDepreciation())
                        ->money('NGN'),
                    TextEntry::make('depreciation_method')->label('Method'),
                    TextEntry::make('useful_life_months')->label('Useful Life (months)'),
                    TextEntry::make('location')->placeholder('-'),
                    TextEntry::make('serial_number')->placeholder('-'),
                    TextEntry::make('custodian.name')->label('Custodian')->placeholder('-'),
                    TextEntry::make('disposal_date')->date('d/m/Y')->placeholder('-'),
                    TextEntry::make('disposal_proceeds')->money('NGN')->placeholder('-'),
                    TextEntry::make('disposal_gain_loss')->label('Disposal Gain / (Loss)')->money('NGN')->placeholder('-'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('-'),
                ])
                ->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('category')->placeholder('-')->toggleable(),
                TextColumn::make('acquisition_date')->date('d/m/Y')->sortable(),
                TextColumn::make('cost')->money('NGN')->sortable(),
                TextColumn::make('accumulated_depreciation')->label('Accum. Dep.')->money('NGN')->toggleable(),
                TextColumn::make('net_book_value')
                    ->label('Net Book Value')
                    ->state(fn (FixedAsset $record): float => $record->netBookValue())
                    ->money('NGN'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (FixedAssetStatus $state): string => $state->color())
                    ->sortable(),
                TextColumn::make('custodian.name')->label('Custodian')->placeholder('-')->toggleable(),
            ])
            ->defaultSort('code')
            ->recordActions([
                ViewAction::make(),
                EditAction::make()
                    ->visible(fn (FixedAsset $record): bool => $record->status !== FixedAssetStatus::Disposed),
                Action::make('capitalize')
                    ->label('Post Acquisition')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('info')
                    ->visible(fn (FixedAsset $record): bool => $record->status !== FixedAssetStatus::Disposed
                        && $record->acquisition_journal_entry_id === null)
                    ->form([
                        DatePicker::make('entry_date')
                            ->label('Posting Date')
                            ->default(fn (FixedAsset $record) => $record->acquisition_date)
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        Select::make('credit_account_id')
                            ->label('Funding Account')
                            ->options(fn (): array => Account::query()
                                ->active()
                                ->where(fn ($query) => $query
                                    ->where('is_cash', true)
                                    ->orWhere('code', config('finance.accounts.accounts_payable')))
                                ->orderBy('code')
                                ->get()
                                ->mapWithKeys(fn (Account $account): array => [
                                    $account->id => "{$account->code} - {$account->name}",
                                ])
                                ->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->action(function (FixedAsset $record, array $data): void {
                        $creditAccount = Account::query()->find($data['credit_account_id']);

                        if (! $creditAccount) {
                            Notification::make()->danger()->title('Select a valid funding account')->send();

                            return;
                        }

                        try {
                            FixedAssetService::capitalize(
                                $record,
                                $creditAccount,
                                auth()->user(),
                                $data['entry_date'],
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Acquisition could not be posted')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Asset acquisition posted')->send();
                    }),
                Action::make('dispose')
                    ->label('Dispose')
                    ->icon('heroicon-o-arrow-right-start-on-rectangle')
                    ->color('danger')
                    ->visible(fn (FixedAsset $record): bool => $record->status !== FixedAssetStatus::Disposed)
                    ->form([
                        DatePicker::make('disposal_date')
                            ->default(now())
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        TextInput::make('proceeds')
                            ->label('Disposal Proceeds')
                            ->numeric()
                            ->prefix('₦')
                            ->minValue(0)
                            ->default(0)
                            ->required(),
                    ])
                    ->requiresConfirmation()
                    ->action(function (FixedAsset $record, array $data): void {
                        try {
                            DepreciationService::dispose(
                                $record,
                                (float) $data['proceeds'],
                                $data['disposal_date'],
                                auth()->user(),
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Asset could not be disposed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Asset disposed')->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            DepreciationsRelationManager::class,
        ];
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
        return (auth()->user()?->canAccessFinance() ?? false)
            && $record->status !== FixedAssetStatus::Disposed;
    }

    public static function canDelete(Model $record): bool
    {
        return (auth()->user()?->canAccessFinance() ?? false)
            && $record->status !== FixedAssetStatus::Disposed;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFixedAssets::route('/'),
            'create' => CreateFixedAsset::route('/create'),
            'view' => ViewFixedAsset::route('/{record}'),
            'edit' => EditFixedAsset::route('/{record}/edit'),
        ];
    }
}
