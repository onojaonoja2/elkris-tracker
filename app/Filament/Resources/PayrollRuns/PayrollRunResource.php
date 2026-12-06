<?php

namespace App\Filament\Resources\PayrollRuns;

use App\Enums\PayrollRunStatus;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Filament\Resources\PayrollRuns\Pages\CreatePayrollRun;
use App\Filament\Resources\PayrollRuns\Pages\ListPayrollRuns;
use App\Filament\Resources\PayrollRuns\Pages\ViewPayrollRun;
use App\Filament\Resources\PayrollRuns\RelationManagers\PayrollItemsRelationManager;
use App\Models\Account;
use App\Models\PayrollRun;
use App\Services\PayrollService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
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

class PayrollRunResource extends Resource
{
    use HasRoleBasedNavigationGroup;

    protected static ?string $model = PayrollRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $navigationLabel = 'Payroll';

    protected static ?string $recordTitleAttribute = 'reference';

    protected static ?int $navigationSort = 130;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
        'hr',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            DatePicker::make('period_start')
                ->default(now()->startOfMonth())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            DatePicker::make('period_end')
                ->default(now()->endOfMonth())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            DatePicker::make('pay_date')
                ->default(now()->endOfMonth())
                ->native(false)
                ->displayFormat('d/m/Y'),
            Textarea::make('notes')
                ->rows(2)
                ->columnSpanFull(),
        ])->columns(2);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Payroll Run')
                ->schema([
                    TextEntry::make('reference'),
                    TextEntry::make('status')->badge()->color(fn (PayrollRunStatus $state): string => $state->color()),
                    TextEntry::make('period_start')->date('d/m/Y'),
                    TextEntry::make('period_end')->date('d/m/Y'),
                    TextEntry::make('pay_date')->date('d/m/Y')->placeholder('-'),
                    TextEntry::make('items_count')->label('Employees')->state(fn (PayrollRun $record): int => $record->items()->count()),
                    TextEntry::make('gross_total')->money('NGN'),
                    TextEntry::make('paye_total')->label('PAYE')->money('NGN'),
                    TextEntry::make('pension_employee_total')->label('Pension (Employee)')->money('NGN'),
                    TextEntry::make('pension_employer_total')->label('Pension (Employer)')->money('NGN'),
                    TextEntry::make('nhf_total')->label('NHF')->money('NGN'),
                    TextEntry::make('nsitf_total')->label('NSITF')->money('NGN'),
                    TextEntry::make('itf_total')->label('ITF')->money('NGN'),
                    TextEntry::make('other_deductions_total')->label('Other Deductions')->money('NGN'),
                    TextEntry::make('net_total')->label('Net Pay')->money('NGN'),
                    TextEntry::make('journalEntry.reference')
                        ->label('Journal')
                        ->placeholder('-')
                        ->visible(fn (): bool => auth()->user()?->isPayrollApprover() ?? false),
                    TextEntry::make('paymentJournalEntry.reference')
                        ->label('Payment Journal')
                        ->placeholder('-')
                        ->visible(fn (): bool => auth()->user()?->isPayrollApprover() ?? false),
                    TextEntry::make('approver.name')->label('Approved By')->placeholder('-'),
                    TextEntry::make('approved_at')->dateTime('d/m/Y H:i')->placeholder('-'),
                    TextEntry::make('paid_at')->dateTime('d/m/Y H:i')->placeholder('-'),
                    TextEntry::make('notes')->columnSpanFull()->placeholder('-'),
                ])
                ->columns(4),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('reference')->searchable()->sortable(),
                TextColumn::make('period_start')->label('Period')->date('d/m/Y')->sortable(),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (PayrollRunStatus $state): string => $state->color())
                    ->sortable(),
                TextColumn::make('items_count')->label('Employees')->counts('items'),
                TextColumn::make('gross_total')->label('Gross')->money('NGN'),
                TextColumn::make('paye_total')->label('PAYE')->money('NGN')->toggleable(),
                TextColumn::make('pension_employee_total')->label('Pension')->money('NGN')->toggleable(),
                TextColumn::make('nhf_total')->label('NHF')->money('NGN')->toggleable(),
                TextColumn::make('net_total')->label('Net Pay')->money('NGN'),
                TextColumn::make('pay_date')->date('d/m/Y')->placeholder('-')->toggleable(),
            ])
            ->defaultSort('period_end', 'desc')
            ->recordActions([
                ViewAction::make(),
                Action::make('calculate')
                    ->label('Calculate')
                    ->icon('heroicon-o-calculator')
                    ->color('info')
                    ->visible(fn (PayrollRun $record): bool => (auth()->user()?->isPayrollViewer() ?? false)
                        && in_array($record->status, [PayrollRunStatus::Draft, PayrollRunStatus::Calculated], true))
                    ->requiresConfirmation()
                    ->action(function (PayrollRun $record): void {
                        try {
                            PayrollService::calculate($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Payroll could not be calculated')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Payroll calculated')->send();
                    }),
                Action::make('approve')
                    ->label('Approve')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PayrollRun $record): bool => (auth()->user()?->isPayrollApprover() ?? false)
                        && $record->status === PayrollRunStatus::Calculated
                        && ((auth()->user()?->isSeniorFinanceApprover() ?? false)
                            || (float) config('finance.payroll_approval_threshold', 0) <= 0
                            || (float) $record->gross_total <= (float) config('finance.payroll_approval_threshold', 0)))
                    ->requiresConfirmation()
                    ->action(function (PayrollRun $record): void {
                        try {
                            PayrollService::approve($record, auth()->user());
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Payroll could not be approved')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Payroll approved and posted')->send();
                    }),
                Action::make('pay')
                    ->label('Pay')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (PayrollRun $record): bool => (auth()->user()?->isPayrollApprover() ?? false)
                        && $record->status === PayrollRunStatus::Approved
                        && ((auth()->user()?->isSeniorFinanceApprover() ?? false)
                            || (float) config('finance.payroll_approval_threshold', 0) <= 0
                            || (float) $record->gross_total <= (float) config('finance.payroll_approval_threshold', 0)))
                    ->form([
                        Select::make('bank_account_id')
                            ->label('Bank / Cash Account')
                            ->options(fn (): array => Account::query()->active()->where('is_cash', true)->orderBy('code')->get()->mapWithKeys(fn (Account $account): array => [$account->id => "{$account->code} - {$account->name}"])->all())
                            ->required(),
                    ])
                    ->action(function (PayrollRun $record, array $data): void {
                        try {
                            PayrollService::pay($record, auth()->user(), (int) $data['bank_account_id']);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Payroll could not be paid')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                            return;
                        }

                        Notification::make()->success()->title('Payroll marked as paid')->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PayrollItemsRelationManager::class,
        ];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->isPayrollViewer() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isPayrollViewer() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayrollRuns::route('/'),
            'create' => CreatePayrollRun::route('/create'),
            'view' => ViewPayrollRun::route('/{record}'),
        ];
    }
}
