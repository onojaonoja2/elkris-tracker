<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoicePaymentService;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class InvoicePaymentActions
{
    public static function forInvoice(string $name = 'redeemInvoicePayment'): Action
    {
        return self::paymentFields(
            Action::make($name)
                ->label('Fulfil / Redeem')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (Invoice $record): bool => InvoicePaymentService::canRedeem($record))
                ->modalHeading(fn (Invoice $record): string => 'Fulfil / Redeem Invoice '.$record->number)
                ->modalDescription(fn (Invoice $record): string => 'Outstanding balance: ₦'
                    .number_format($record->outstandingBalance(), 2)
                    .'. Full payment settles the balance; Partial records the amount entered. A receipt voucher and ledger postings are created immediately.'),
        )->action(function (Invoice $record, array $data): void {
            self::submit($record, $data);
        });
    }

    public static function forCustomer(string $name = 'redeemCustomerPayment', ?Closure $resolveCustomer = null): Action
    {
        $resolveCustomer ??= fn (Customer|Order $record): ?Customer => $record instanceof Order
            ? $record->customer
            : $record;

        return Action::make($name)
            ->label('Fulfil / Redeem')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->visible(function (Customer|Order $record) use ($resolveCustomer): bool {
                $actor = auth()->user();
                $customer = $resolveCustomer($record);

                return $actor instanceof User
                    && $actor->canManageStaffOrderFulfilment()
                    && $customer instanceof Customer
                    && self::eligibleInvoices($customer)->isNotEmpty();
            })
            ->modalHeading('Fulfil / Redeem Customer Payment')
            ->modalDescription(function (Customer|Order $record) use ($resolveCustomer): string {
                $customer = $resolveCustomer($record);

                return ($customer instanceof Customer ? $customer->customer_name.': ' : '')
                    .'Select an outstanding invoice. Full payment settles the balance; Partial records the amount entered. A receipt voucher and ledger postings are created immediately.';
            })
            ->form(function (Customer|Order $record) use ($resolveCustomer): array {
                $customer = $resolveCustomer($record);

                if (! $customer instanceof Customer) {
                    return [];
                }

                return [
                    Select::make('invoice_id')
                        ->label('Outstanding Invoice')
                        ->options(fn (): array => self::invoiceOptions($customer))
                        ->required()
                        ->live()
                        ->searchable(),
                    ...self::paymentFormFields(),
                ];
            })
            ->action(function (Customer|Order $record, array $data) use ($resolveCustomer): void {
                $customer = $resolveCustomer($record);
                $invoiceId = $data['invoice_id'] ?? null;

                if (! $customer instanceof Customer || blank($invoiceId)) {
                    Notification::make()
                        ->danger()
                        ->title('Payment could not be recorded')
                        ->body('Select a valid customer invoice.')
                        ->send();

                    return;
                }

                $invoice = Invoice::query()
                    ->whereKey($invoiceId)
                    ->where('customer_id', $customer->id)
                    ->first();

                if (! $invoice) {
                    Notification::make()
                        ->danger()
                        ->title('Payment could not be recorded')
                        ->body('The selected invoice does not belong to this customer.')
                        ->send();

                    return;
                }

                self::submit($invoice, $data);
            });
    }

    public static function eligibleInvoices(Customer $customer): Collection
    {
        return Invoice::query()
            ->where('customer_id', $customer->id)
            ->where('type', InvoiceType::Sales->value)
            ->whereIn('status', [InvoiceStatus::Posted->value, InvoiceStatus::PartiallyPaid->value])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Invoice $invoice): bool => $invoice->outstandingBalance() > 0.005)
            ->values();
    }

    /**
     * @return array<int, string>
     */
    private static function invoiceOptions(Customer $customer): array
    {
        return self::eligibleInvoices($customer)
            ->mapWithKeys(fn (Invoice $invoice): array => [
                $invoice->id => $invoice->number
                    .($invoice->order_id ? " (Order #{$invoice->order_id})" : '')
                    .' — Outstanding ₦'.number_format($invoice->outstandingBalance(), 2),
            ])
            ->all();
    }

    /**
     * @return array<int, mixed>
     */
    private static function paymentFormFields(): array
    {
        return [
            Select::make('payment_status')
                ->label('Payment Status')
                ->options([
                    'full' => 'Full Payment',
                    'partial' => 'Partial Payment',
                ])
                ->default('full')
                ->required()
                ->live(),
            TextInput::make('amount_paid')
                ->label('Amount Paid (₦)')
                ->numeric()
                ->prefix('₦')
                ->minValue(0.01)
                ->visible(fn (Get $get): bool => $get('payment_status') === 'partial')
                ->required(fn (Get $get): bool => $get('payment_status') === 'partial')
                ->helperText(function (Get $get): string {
                    $invoiceId = $get('invoice_id');

                    if (blank($invoiceId)) {
                        return 'Must be less than the outstanding invoice balance.';
                    }

                    $invoice = Invoice::query()->find($invoiceId);

                    return $invoice
                        ? 'Must be less than the outstanding balance of ₦'.number_format($invoice->outstandingBalance(), 2).'.'
                        : 'Must be less than the outstanding invoice balance.';
                }),
            Select::make('payment_method')
                ->label('Payment Method')
                ->options(InvoicePaymentService::PAYMENT_METHODS)
                ->default('bank_transfer')
                ->required(),
            DatePicker::make('payment_date')
                ->label('Payment Date')
                ->default(now())
                ->native(false)
                ->displayFormat('d/m/Y')
                ->required(),
            TextInput::make('reference')
                ->label('Reference (optional)')
                ->maxLength(255),
        ];
    }

    private static function paymentFields(Action $action): Action
    {
        return $action->form(self::paymentFormFields());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function submit(Invoice $invoice, array $data): void
    {
        try {
            $actor = auth()->user();

            if (! $actor instanceof User) {
                throw ValidationException::withMessages([
                    'payment_status' => 'You are not authorised to redeem invoice payments.',
                ]);
            }

            $voucher = InvoicePaymentService::redeem($invoice, $actor, $data);
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Payment could not be recorded')
                ->body(collect($exception->errors())->flatten()->implode(' '))
                ->send();

            return;
        }

        $invoice->refresh();
        $allocatedInvoice = $voucher->allocations->first()?->invoice?->fresh() ?? $invoice;

        Notification::make()
            ->success()
            ->title('Invoice payment recorded')
            ->body('Receipt '.$voucher->number.' posted for ₦'.number_format((float) $voucher->amount, 2)
                .". Invoice {$allocatedInvoice->number} is {$allocatedInvoice->status->getLabel()} with a balance of ₦"
                .number_format((float) $allocatedInvoice->balance, 2).'.')
            ->send();
    }
}
