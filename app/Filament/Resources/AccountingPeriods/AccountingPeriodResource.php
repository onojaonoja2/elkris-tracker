<?php

namespace App\Filament\Resources\AccountingPeriods;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\AccountingPeriods\Pages\CreateAccountingPeriod;
use App\Filament\Resources\AccountingPeriods\Pages\EditAccountingPeriod;
use App\Filament\Resources\AccountingPeriods\Pages\ListAccountingPeriods;
use App\Models\AccountingPeriod;
use App\Services\AccountingPeriodService;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class AccountingPeriodResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = AccountingPeriod::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Accounting Periods';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?int $navigationSort = 105;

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
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            DatePicker::make('start_date')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required()
                ->rules([
                    fn (Get $get, ?AccountingPeriod $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        $endDate = $get('end_date');

                        if (blank($value) || blank($endDate)) {
                            return;
                        }

                        $query = AccountingPeriod::query()
                            ->whereDate('start_date', $value)
                            ->whereDate('end_date', $endDate);

                        if ($record) {
                            $query->whereKeyNot($record->getKey());
                        }

                        if ($query->exists()) {
                            $fail('An accounting period with these start and end dates already exists.');
                        }
                    },
                ]),
            DatePicker::make('end_date')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required()
                ->afterOrEqual('start_date'),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('start_date')->date('d/m/Y')->sortable(),
                TextColumn::make('end_date')->date('d/m/Y')->sortable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('closed_at')->dateTime('d/m/Y H:i')->placeholder('—'),
                TextColumn::make('closer.name')->label('Closed By')->placeholder('—'),
            ])
            ->defaultSort('start_date', 'desc')
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => auth()->user()?->canManageFinanceMasterData() ?? false),
                Action::make('close')
                    ->label('Close Period')
                    ->icon('heroicon-o-lock-closed')
                    ->color('danger')
                    ->visible(fn (AccountingPeriod $record): bool => $record->isOpen()
                        && (auth()->user()?->canManageFinanceSetup() ?? false))
                    ->requiresConfirmation()
                    ->modalDescription('No journal entries can be posted into this period after it is closed.')
                    ->action(function (AccountingPeriod $record): void {
                        try {
                            AccountingPeriodService::close($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Period could not be closed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Accounting period closed')->send();
                    }),
                Action::make('reopen')
                    ->label('Reopen Period')
                    ->icon('heroicon-o-lock-open')
                    ->color('warning')
                    ->visible(fn (AccountingPeriod $record): bool => ! $record->isOpen()
                        && (auth()->user()?->canManageFinanceSetup() ?? false))
                    ->requiresConfirmation()
                    ->action(function (AccountingPeriod $record): void {
                        try {
                            AccountingPeriodService::reopen($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Period could not be reopened')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Accounting period reopened')->send();
                    }),
            ]);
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
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAccountingPeriods::route('/'),
            'create' => CreateAccountingPeriod::route('/create'),
            'edit' => EditAccountingPeriod::route('/{record}/edit'),
        ];
    }
}
