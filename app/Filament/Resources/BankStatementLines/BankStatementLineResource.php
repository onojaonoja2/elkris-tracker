<?php

namespace App\Filament\Resources\BankStatementLines;

use App\Enums\BankStatementLineStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\BankStatementLines\Pages\CreateBankStatementLine;
use App\Filament\Resources\BankStatementLines\Pages\ListBankStatementLines;
use App\Models\Account;
use App\Models\BankStatementLine;
use App\Models\JournalLine;
use App\Services\BankReconciliationService;
use App\Support\BankStatementCsvTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class BankStatementLineResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = BankStatementLine::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingLibrary;

    protected static ?string $navigationLabel = 'Bank Reconciliation';

    protected static ?string $recordTitleAttribute = 'description';

    protected static ?int $navigationSort = 106;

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
            Select::make('bank_account_id')
                ->label('Bank Account')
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
            DatePicker::make('statement_date')
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            TextInput::make('description')
                ->required()
                ->maxLength(255),
            TextInput::make('reference')
                ->maxLength(255),
            Select::make('type')
                ->options([
                    'credit' => 'Deposit / Credit',
                    'debit' => 'Withdrawal / Debit',
                ])
                ->required(),
            TextInput::make('amount')
                ->numeric()
                ->prefix('₦')
                ->minValue(0.01)
                ->required(),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('bankAccount.name')->label('Bank Account')->sortable(),
                TextColumn::make('statement_date')->date('d/m/Y')->sortable(),
                TextColumn::make('description')->searchable()->limit(40),
                TextColumn::make('reference')->placeholder('—')->toggleable(),
                TextColumn::make('type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'credit' ? 'Deposit' : 'Withdrawal')
                    ->color(fn (string $state): string => $state === 'credit' ? 'success' : 'danger'),
                TextColumn::make('amount')->money('NGN')->sortable(),
                TextColumn::make('status')->badge()->sortable(),
                TextColumn::make('matchedJournalLine.journalEntry.reference')
                    ->label('Matched Journal')
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->defaultSort('statement_date', 'desc')
            ->headerActions([
                CreateAction::make(),
                Action::make('downloadSampleCsv')
                    ->label('Download sample CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->action(fn () => response()->streamDownload(
                        function (): void {
                            echo BankStatementCsvTemplate::contents();
                        },
                        'bank-statement-sample.csv',
                        ['Content-Type' => 'text/csv'],
                    )),
                Action::make('importCsv')
                    ->label('Import CSV')
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('info')
                    ->form([
                        Select::make('bank_account_id')
                            ->label('Bank Account')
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
                        FileUpload::make('file')
                            ->label('Bank statement CSV')
                            ->disk('local')
                            ->directory('bank-imports')
                            ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel'])
                            ->required(),
                    ])
                    ->action(function (array $data): void {
                        $contents = Storage::disk('local')->get($data['file']);
                        $bank = Account::query()->find($data['bank_account_id']);

                        if (! $bank) {
                            Notification::make()
                                ->danger()
                                ->title('Bank account not found')
                                ->send();

                            return;
                        }

                        $result = BankReconciliationService::importCsv($bank, $contents, auth()->user());

                        if ($result->hasErrors()) {
                            Notification::make()
                                ->danger()
                                ->title('Statement not imported')
                                ->body($result->errorSummary())
                                ->send();

                            return;
                        }

                        if ($result->imported === 0) {
                            Notification::make()
                                ->warning()
                                ->title('No new statement lines')
                                ->body("Skipped {$result->duplicates} duplicate statement line(s).")
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title("Imported {$result->imported} statement line(s)")
                            ->body($result->duplicates > 0
                                ? "Skipped {$result->duplicates} duplicate statement line(s)."
                                : 'All rows were imported.')
                            ->send();
                    }),
            ])
            ->recordActions([
                Action::make('match')
                    ->label('Match')
                    ->icon('heroicon-o-link')
                    ->color('success')
                    ->visible(fn (BankStatementLine $record): bool => $record->status === BankStatementLineStatus::Unmatched)
                    ->form([
                        Select::make('journal_line_id')
                            ->label('Journal Line')
                            ->options(fn (BankStatementLine $record): array => BankReconciliationService::candidateJournalLines($record)
                                ->mapWithKeys(fn (JournalLine $line): array => [
                                    $line->id => trim(implode(' · ', array_filter([
                                        $line->journalEntry->reference,
                                        $line->description ?? $line->journalEntry->description,
                                        $line->journalEntry->entry_date?->format('d/m/Y'),
                                        '₦'.number_format((float) ($line->debit > 0 ? $line->debit : $line->credit), 2),
                                    ]))),
                                ])
                                ->all())
                            ->searchable()
                            ->required(),
                    ])
                    ->action(function (BankStatementLine $record, array $data): void {
                        try {
                            $journalLine = JournalLine::query()->findOrFail($data['journal_line_id']);
                            BankReconciliationService::match($record, $journalLine, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Reconciliation failed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Statement line reconciled')->send();
                    }),
                Action::make('unmatch')
                    ->label('Unmatch')
                    ->icon('heroicon-o-x-mark')
                    ->color('warning')
                    ->visible(fn (BankStatementLine $record): bool => $record->status === BankStatementLineStatus::Matched)
                    ->requiresConfirmation()
                    ->action(function (BankStatementLine $record): void {
                        try {
                            BankReconciliationService::unmatch($record);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Could not unmatch')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Statement line unmatched')->send();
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
        return $record->status === BankStatementLineStatus::Unmatched
            && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBankStatementLines::route('/'),
            'create' => CreateBankStatementLine::route('/create'),
        ];
    }
}
