<?php

namespace App\Filament\Resources\JournalEntries;

use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Navigation\HidesFinanceNavigationFromSupervisors;
use App\Filament\Resources\JournalEntries\Pages\CreateJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\EditJournalEntry;
use App\Filament\Resources\JournalEntries\Pages\ListJournalEntries;
use App\Filament\Resources\JournalEntries\Pages\ViewJournalEntry;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\AccountingService;
use App\Services\FinanceDocumentService;
use App\Support\FinanceDocumentReviewActions;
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
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class JournalEntryResource extends Resource
{
    use HasRoleBasedNavigationGroup;
    use HidesFinanceNavigationFromSupervisors;

    protected static ?string $model = JournalEntry::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $navigationLabel = 'Journal Entries';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 101;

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
            DatePicker::make('entry_date')
                ->label('Entry Date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            TextInput::make('reference')
                ->label('Reference')
                ->helperText('Leave blank to generate the next journal number.')
                ->maxLength(50),
            Textarea::make('description')
                ->required()
                ->rows(2)
                ->columnSpanFull(),
            Repeater::make('lines')
                ->label('Journal Lines')
                ->schema([
                    Select::make('account_id')
                        ->label('Account')
                        ->options(fn (): array => Account::query()
                            ->active()
                            ->orderBy('code')
                            ->get()
                            ->mapWithKeys(fn (Account $account): array => [
                                $account->id => "{$account->code} - {$account->name}",
                            ])
                            ->all())
                        ->searchable()
                        ->required(),
                    TextInput::make('debit')
                        ->numeric()
                        ->prefix('₦')
                        ->default(0)
                        ->minValue(0),
                    TextInput::make('credit')
                        ->numeric()
                        ->prefix('₦')
                        ->default(0)
                        ->minValue(0),
                    TextInput::make('description')
                        ->label('Line Description')
                        ->maxLength(255),
                ])
                ->columns(4)
                ->defaultItems(2)
                ->minItems(2)
                ->required()
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Journal Entry')
                ->schema([
                    TextEntry::make('reference'),
                    TextEntry::make('entry_date')->date('d/m/Y'),
                    TextEntry::make('status')
                        ->badge()
                        ->state(fn (JournalEntry $record): string => $record->approvalStatusLabel())
                        ->color(fn (JournalEntry $record): string => $record->approvalStatusColor()),
                    TextEntry::make('description')->columnSpanFull(),
                    TextEntry::make('creator.name')->label('Created By')->placeholder('System'),
                    TextEntry::make('poster.name')->label('Posted By')->placeholder('—'),
                    TextEntry::make('posted_at')->dateTime('d/m/Y H:i')->placeholder('—'),
                    TextEntry::make('flag_status')
                        ->label('Flag')
                        ->badge()
                        ->state(fn (JournalEntry $record): string => $record->isFlagged()
                            ? 'Flagged'
                            : ($record->flag_resolved_at ? 'Resolved' : '—'))
                        ->color(fn (JournalEntry $record): string => $record->isFlagged()
                            ? 'danger'
                            : ($record->flag_resolved_at ? 'success' : 'gray')),
                    TextEntry::make('flag_reason')->label('Flag Reason')->placeholder('—'),
                    TextEntry::make('flaggedBy.name')->label('Flagged By')->placeholder('—'),
                    TextEntry::make('flag_resolution_notes')->label('Resolution Notes')->placeholder('—'),
                ])
                ->columns(3),
            RepeatableEntry::make('lines')
                ->schema([
                    TextEntry::make('account.code')->label('Code'),
                    TextEntry::make('account.name')->label('Account'),
                    TextEntry::make('description')->placeholder('—'),
                    TextEntry::make('debit')->money('NGN'),
                    TextEntry::make('credit')->money('NGN'),
                ])
                ->columns(5)
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('entry_date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('description')
                    ->limit(45)
                    ->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->state(fn (JournalEntry $record): string => $record->approvalStatusLabel())
                    ->color(fn (JournalEntry $record): string => $record->approvalStatusColor())
                    ->sortable(),
                TextColumn::make('debit_total')
                    ->label('Debit')
                    ->state(fn (JournalEntry $record): float => $record->totalDebit())
                    ->money('NGN'),
                TextColumn::make('credit_total')
                    ->label('Credit')
                    ->state(fn (JournalEntry $record): float => $record->totalCredit())
                    ->money('NGN'),
                TextColumn::make('flag_status')
                    ->label('Flag')
                    ->badge()
                    ->state(fn (JournalEntry $record): string => $record->isFlagged()
                        ? 'Flagged'
                        : ($record->flag_resolved_at ? 'Resolved' : '—'))
                    ->color(fn (JournalEntry $record): string => $record->isFlagged()
                        ? 'danger'
                        : ($record->flag_resolved_at ? 'success' : 'gray'))
                    ->toggleable(),
                TextColumn::make('creator.name')
                    ->label('Created By')
                    ->placeholder('System')
                    ->toggleable(),
                TextColumn::make('poster.name')
                    ->label('Posted By')
                    ->placeholder('-')
                    ->toggleable(),
            ])
            ->defaultSort('entry_date', 'desc')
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
                    ->visible(fn (JournalEntry $record): bool => $record->isDraft()),
                FinanceDocumentReviewActions::flag(),
                FinanceDocumentReviewActions::resolve(),
                Action::make('approve')
                    ->label('Post')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (JournalEntry $record): bool => $record->isDraft()
                        && (auth()->user()?->isFinanceViewer() ?? false))
                    ->requiresConfirmation()
                    ->action(function (JournalEntry $record): void {
                        try {
                            FinanceDocumentService::approve($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Journal could not be posted')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Journal entry posted')->send();
                    }),
                Action::make('reverse')
                    ->label('Reverse')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (JournalEntry $record): bool => $record->isPosted()
                        && (auth()->user()?->hasAnyRole(['admin', 'manager', 'general_manager']) ?? false))
                    ->form([
                        Textarea::make('reason')
                            ->label('Reversal Reason')
                            ->required(),
                    ])
                    ->action(function (JournalEntry $record, array $data): void {
                        try {
                            AccountingService::reverse($record, auth()->user(), $data['reason']);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('Journal could not be reversed')
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()->success()->title('Reversal entry posted')->send();
                    }),
                DeleteAction::make()
                    ->visible(fn (JournalEntry $record): bool => $record->isDraft()),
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
        return $record->isDraft() && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return $record->isDraft() && (auth()->user()?->canAccessFinance() ?? false);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListJournalEntries::route('/'),
            'create' => CreateJournalEntry::route('/create'),
            'edit' => EditJournalEntry::route('/{record}/edit'),
            'view' => ViewJournalEntry::route('/{record}'),
        ];
    }
}
