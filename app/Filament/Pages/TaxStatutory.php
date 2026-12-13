<?php

namespace App\Filament\Pages;

use App\Enums\StatutoryRemittanceType;
use App\Filament\Navigation\HasRoleBasedNavigationGroup;
use App\Models\Account;
use App\Models\StatutoryRemittance;
use App\Services\TaxStatutoryService;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TaxStatutory extends Page
{
    use HasRoleBasedNavigationGroup;

    protected static string $routePath = '/tax-statutory';

    protected static ?string $slug = 'tax-statutory';

    protected static ?string $title = 'Tax & Statutory';

    protected static ?string $navigationLabel = 'Tax & Statutory';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static ?int $navigationSort = 131;

    protected static array $navigationRoles = [
        'admin',
        'general_manager',
        'manager',
        'accountant',
        'general_accountant',
        'auditor',
    ];

    protected string $view = 'filament.pages.tax-statutory';

    public string $tab = 'vat';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return auth()->check() && auth()->user()->canAccessFinance();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && ! auth()->user()->hasRole('supervisor');
    }

    public function mount(): void
    {
        $this->from = now()->startOfMonth()->toDateString();
        $this->to = now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, ['vat', 'wht', 'payroll'], true) ? $tab : 'vat';
    }

    /**
     * @return array{from: Carbon, to: Carbon}
     */
    private function period(): array
    {
        try {
            $from = Carbon::parse($this->from ?: now()->startOfMonth());
            $to = Carbon::parse($this->to ?: now());
        } catch (\Throwable) {
            $from = now()->startOfMonth();
            $to = now();
        }

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * @return array<string, mixed>
     */
    public function vat(): array
    {
        $period = $this->period();

        return TaxStatutoryService::vatSummary($period['from'], $period['to']);
    }

    /**
     * @return array<string, mixed>
     */
    public function wht(): array
    {
        $period = $this->period();

        return TaxStatutoryService::whtSummary($period['from'], $period['to']);
    }

    /**
     * @return array<string, mixed>
     */
    public function payroll(): array
    {
        $period = $this->period();

        return TaxStatutoryService::payrollSummary($period['from'], $period['to']);
    }

    /**
     * @return Collection<int, StatutoryRemittance>
     */
    public function remittances(): Collection
    {
        $period = $this->period();

        return TaxStatutoryService::remittances($period['from'], $period['to']);
    }

    /**
     * @return array<int, string>
     */
    public function bankAccounts(): array
    {
        return Account::query()
            ->active()
            ->where('is_cash', true)
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Account $account): array => [$account->id => "{$account->code} - {$account->name}"])
            ->all();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('remit')
                ->label('Record Remittance')
                ->icon('heroicon-o-paper-airplane')
                ->color('success')
                ->form([
                    Select::make('type')
                        ->label('Liability')
                        ->options(StatutoryRemittanceType::optionsWithoutNetPay())
                        ->required(),
                    TextInput::make('amount')
                        ->numeric()
                        ->prefix('₦')
                        ->minValue(0.01)
                        ->required(),
                    DatePicker::make('period_start')->label('Period Start')->default(now()->startOfMonth())->native(false)->displayFormat('d/m/Y')->required(),
                    DatePicker::make('period_end')->label('Period End')->default(now()->endOfMonth())->native(false)->displayFormat('d/m/Y')->required(),
                    DatePicker::make('remittance_date')->label('Remittance Date')->default(now())->native(false)->displayFormat('d/m/Y')->required(),
                    Select::make('bank_account_id')
                        ->label('Bank / Cash Account')
                        ->options(fn (): array => $this->bankAccounts())
                        ->required(),
                    TextInput::make('reference')->maxLength(255),
                    Textarea::make('notes')->rows(2)->columnSpanFull(),
                ])
                ->action(function (array $data): void {
                    $type = $data['type'] instanceof StatutoryRemittanceType
                        ? $data['type']
                        : StatutoryRemittanceType::tryFrom((string) $data['type']);
                    $bank = Account::query()->find($data['bank_account_id']);

                    if (! $type || ! $bank) {
                        Notification::make()->danger()->title('Select a liability and bank account')->send();

                        return;
                    }

                    try {
                        TaxStatutoryService::remit(
                            $type,
                            (float) $data['amount'],
                            $data['remittance_date'],
                            $bank,
                            auth()->user(),
                            $data['period_start'],
                            $data['period_end'],
                            $data['reference'] ?? null,
                            $data['notes'] ?? null,
                        );
                    } catch (ValidationException $exception) {
                        Notification::make()
                            ->danger()
                            ->title('Remittance could not be recorded')
                            ->body(collect($exception->errors())->flatten()->implode(' '))
                            ->send();

                        return;
                    }

                    Notification::make()->success()->title('Remittance recorded and posted')->send();
                }),
            Action::make('export')
                ->label('Export Current Tab')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('info')
                ->action(fn (): StreamedResponse => $this->export()),
        ];
    }

    private function export(): StreamedResponse
    {
        if ($this->tab === 'vat') {
            return $this->exportVat();
        }

        if ($this->tab === 'wht') {
            return $this->exportWht();
        }

        return $this->exportPayroll();
    }

    private function exportVat(): StreamedResponse
    {
        $data = $this->vat();

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['VAT Return']);
            fputcsv($handle, ['Output VAT', $data['output_vat']]);
            fputcsv($handle, ['Input VAT', $data['input_vat']]);
            fputcsv($handle, ['Net VAT Payable', $data['net_vat']]);
            fputcsv($handle, []);
            fputcsv($handle, ['Type', 'Invoice', 'Party', 'Date', 'Subtotal', 'VAT', 'Total']);

            foreach ($data['sales'] as $invoice) {
                fputcsv($handle, ['Sales', $invoice->number, $invoice->customer?->customer_name, $invoice->invoice_date?->format('d/m/Y'), $invoice->subtotal, $invoice->tax_total, $invoice->total]);
            }

            foreach ($data['purchases'] as $invoice) {
                fputcsv($handle, ['Purchase', $invoice->number, $invoice->supplier?->name ?? $invoice->vendor_name, $invoice->invoice_date?->format('d/m/Y'), $invoice->subtotal, $invoice->tax_total, $invoice->total]);
            }

            fclose($handle);
        }, 'vat-return-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function exportWht(): StreamedResponse
    {
        $data = $this->wht();

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['WHT Schedule']);
            fputcsv($handle, ['Expected WHT', $data['expected_wht']]);
            fputcsv($handle, ['Withheld WHT', $data['withheld_wht']]);
            fputcsv($handle, ['Remitted WHT', $data['remitted_wht']]);
            fputcsv($handle, ['Outstanding WHT', $data['outstanding_wht']]);
            fputcsv($handle, []);
            fputcsv($handle, ['Type', 'Reference', 'Party', 'Date', 'Base', 'Rate', 'WHT']);

            foreach ($data['purchase_invoices'] as $invoice) {
                fputcsv($handle, ['Purchase Invoice', $invoice->number, $invoice->supplier?->name ?? $invoice->vendor_name, $invoice->invoice_date?->format('d/m/Y'), $invoice->subtotal, $invoice->wht_rate, $invoice->wht_amount]);
            }

            foreach ($data['vouchers'] as $voucher) {
                fputcsv($handle, ['Payment Voucher', $voucher->number, $voucher->party_name, $voucher->voucher_date?->format('d/m/Y'), $voucher->amount, $voucher->wht_rate, $voucher->wht_amount]);
            }

            fclose($handle);
        }, 'wht-schedule-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }

    private function exportPayroll(): StreamedResponse
    {
        $data = $this->payroll();

        return response()->streamDownload(function () use ($data): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Payroll Statutory Summary']);
            fputcsv($handle, ['Gross', $data['gross']]);
            fputcsv($handle, ['PAYE', $data['paye']]);
            fputcsv($handle, ['Pension (Employee)', $data['pension_employee']]);
            fputcsv($handle, ['Pension (Employer)', $data['pension_employer']]);
            fputcsv($handle, ['NHF', $data['nhf']]);
            fputcsv($handle, ['NSITF', $data['nsitf']]);
            fputcsv($handle, ['ITF', $data['itf']]);
            fputcsv($handle, ['Net Pay', $data['net_pay']]);
            fputcsv($handle, []);
            fputcsv($handle, ['Run', 'Period Start', 'Period End', 'Status', 'Gross', 'PAYE', 'Pension', 'NHF', 'NSITF', 'ITF', 'Net Pay']);

            foreach ($data['runs'] as $run) {
                fputcsv($handle, [$run->reference, $run->period_start?->format('d/m/Y'), $run->period_end?->format('d/m/Y'), $run->status->getLabel(), $run->gross_total, $run->paye_total, (float) $run->pension_employee_total + (float) $run->pension_employer_total, $run->nhf_total, $run->nsitf_total, $run->itf_total, $run->net_total]);
            }

            fclose($handle);
        }, 'payroll-statutory-'.now()->format('Ymd_His').'.csv', ['Content-Type' => 'text/csv']);
    }
}
