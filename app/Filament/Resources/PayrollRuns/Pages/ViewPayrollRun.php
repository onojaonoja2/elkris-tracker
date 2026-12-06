<?php

namespace App\Filament\Resources\PayrollRuns\Pages;

use App\Enums\PayrollRunStatus;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Models\Account;
use App\Services\PayrollDocumentExporter;
use App\Services\PayrollService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Validation\ValidationException;

class ViewPayrollRun extends ViewRecord
{
    protected static string $resource = PayrollRunResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pdf')
                ->label('Download Summary')
                ->icon('heroicon-o-document-arrow-down')
                ->color('gray')
                ->action(fn () => PayrollDocumentExporter::payrollSummary($this->record)),
            Action::make('calculate')
                ->label('Calculate')
                ->icon('heroicon-o-calculator')
                ->color('info')
                ->visible(fn (): bool => (auth()->user()?->isPayrollViewer() ?? false)
                    && in_array($this->record->status, [PayrollRunStatus::Draft, PayrollRunStatus::Calculated], true))
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        PayrollService::calculate($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Payroll could not be calculated')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Payroll calculated')->send();
                }),
            Action::make('approve')
                ->label('Approve & Post')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->visible(fn (): bool => (auth()->user()?->isPayrollApprover() ?? false)
                    && $this->record->status === PayrollRunStatus::Calculated)
                ->requiresConfirmation()
                ->action(function (): void {
                    try {
                        PayrollService::approve($this->record, auth()->user());
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Payroll could not be approved')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Payroll approved and posted')->send();
                }),
            Action::make('pay')
                ->label('Pay Salaries')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (): bool => (auth()->user()?->isPayrollApprover() ?? false)
                    && $this->record->status === PayrollRunStatus::Approved)
                ->form([
                    Select::make('bank_account_id')
                        ->label('Bank / Cash Account')
                        ->options(fn (): array => Account::query()->active()->where('is_cash', true)->orderBy('code')->get()->mapWithKeys(fn (Account $account): array => [$account->id => "{$account->code} - {$account->name}"])->all())
                        ->required(),
                ])
                ->action(function (array $data): void {
                    try {
                        PayrollService::pay($this->record, auth()->user(), (int) $data['bank_account_id']);
                    } catch (ValidationException $exception) {
                        Notification::make()->danger()->title('Payroll could not be paid')->body(collect($exception->errors())->flatten()->implode(' '))->send();

                        return;
                    }

                    $this->record->refresh();
                    Notification::make()->success()->title('Payroll marked as paid')->send();
                }),
        ];
    }
}
