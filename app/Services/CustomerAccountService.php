<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\InvoiceType;
use App\Enums\VoucherType;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class CustomerAccountService
{
    /**
     * @return array{
     *     invoices: Collection<int, Invoice>,
     *     payments: Collection<int, PaymentVoucher>,
     *     credit_notes: Collection<int, CreditNote>,
     *     total_invoiced: float,
     *     total_paid: float,
     *     total_credited: float,
     *     total_pending: float,
     *     overdue_amount: float,
     *     unpaid_invoice_count: int,
     *     draft_invoice_count: int,
     *     draft_total: float,
     *     flagged_invoice_count: int,
     *     payment_total: float,
     *     orders_total: float
     * }
     */
    public static function summary(Customer $customer): array
    {
        $invoices = Invoice::query()
            ->where('customer_id', $customer->id)
            ->where('type', InvoiceType::Sales->value)
            ->with(['order', 'flaggedBy', 'flagResolvedBy'])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->get();

        $issuedInvoices = $invoices->reject(fn (Invoice $invoice): bool => in_array(
            $invoice->status,
            [InvoiceStatus::Draft, InvoiceStatus::Void],
            true,
        ));

        $draftInvoices = $invoices->where('status', InvoiceStatus::Draft);

        $payments = PaymentVoucher::query()
            ->where('party_type', Customer::class)
            ->where('party_id', $customer->id)
            ->where('type', VoucherType::Receipt->value)
            ->with(['allocations.invoice'])
            ->orderByDesc('voucher_date')
            ->orderByDesc('id')
            ->get();

        $creditNotes = CreditNote::query()
            ->where('customer_id', $customer->id)
            ->with('invoice')
            ->orderByDesc('credit_note_date')
            ->orderByDesc('id')
            ->get();

        $unpaidInvoices = $issuedInvoices->filter(fn (Invoice $invoice): bool => (float) $invoice->balance > 0.005);

        $overdueAmount = $unpaidInvoices
            ->filter(fn (Invoice $invoice): bool => $invoice->due_date !== null && $invoice->due_date->lt(today()))
            ->sum(fn (Invoice $invoice): float => (float) $invoice->balance);

        return [
            'invoices' => $invoices,
            'payments' => $payments,
            'credit_notes' => $creditNotes,
            'total_invoiced' => round((float) $issuedInvoices->sum('total'), 2),
            'total_paid' => round((float) $issuedInvoices->sum('amount_paid'), 2),
            'total_credited' => round((float) $issuedInvoices->sum('amount_credited'), 2),
            'total_pending' => round((float) $issuedInvoices->sum('balance'), 2),
            'overdue_amount' => round((float) $overdueAmount, 2),
            'unpaid_invoice_count' => $unpaidInvoices->count(),
            'draft_invoice_count' => $draftInvoices->count(),
            'draft_total' => round((float) $draftInvoices->sum('total'), 2),
            'flagged_invoice_count' => $invoices->filter(fn (Invoice $invoice): bool => $invoice->isFlagged())->count(),
            'payment_total' => round((float) $payments->sum('amount'), 2),
            'orders_total' => round((float) $customer->orders()->sum('total_price'), 2),
        ];
    }

    public static function renderSummaryHtml(Customer $customer, bool $compact = false): HtmlString
    {
        $summary = self::summary($customer);
        $invoices = $summary['invoices'];
        $payments = $summary['payments'];

        $html = '<div class="space-y-3 text-sm">';
        $html .= '<div class="grid grid-cols-2 gap-2 md:grid-cols-4">';
        $html .= self::statCard('Invoiced', '₦'.number_format($summary['total_invoiced'], 2), 'text-gray-900 dark:text-gray-100');
        $html .= self::statCard('Paid', '₦'.number_format($summary['total_paid'], 2), 'text-success-700 dark:text-success-400');
        $html .= self::statCard('Pending', '₦'.number_format($summary['total_pending'], 2), 'text-warning-700 dark:text-warning-400');
        $html .= self::statCard('Overdue', '₦'.number_format($summary['overdue_amount'], 2), 'text-danger-700 dark:text-danger-400');
        $html .= '</div>';

        if (! $compact) {
            $html .= '<p class="text-xs text-gray-500">'
                .$invoices->count().' invoice(s), '
                .$summary['unpaid_invoice_count'].' unpaid, '
                .$summary['draft_invoice_count'].' draft, '
                .$summary['flagged_invoice_count'].' flagged.'
                .'</p>';

            if ($summary['draft_invoice_count'] > 0) {
                $html .= '<p class="text-xs text-gray-500">Draft invoices are excluded from the cards above. Draft total: ₦'
                    .number_format($summary['draft_total'], 2).'.</p>';
            }
        }

        if ($invoices->isEmpty()) {
            $html .= '<p class="text-sm text-gray-500">No invoices recorded for this customer.</p>';
        } else {
            $html .= '<div class="overflow-x-auto rounded-lg border border-gray-200">';
            $html .= '<table class="w-full border-collapse text-sm">';
            $html .= '<thead><tr class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase text-gray-500">'
                .'<th class="px-2 py-2">Invoice</th>'
                .'<th class="px-2 py-2">Date</th>'
                .'<th class="px-2 py-2 text-right">Total</th>'
                .'<th class="px-2 py-2 text-right">Paid</th>'
                .'<th class="px-2 py-2 text-right">Pending</th>'
                .'<th class="px-2 py-2">Status</th>'
                .'</tr></thead><tbody>';

            $displayInvoices = $compact ? $invoices->take(5) : $invoices;

            foreach ($displayInvoices as $invoice) {
                $statusLabel = $invoice->status->getLabel();
                $statusClass = match ($invoice->status) {
                    InvoiceStatus::Paid => 'bg-success-100 text-success-800',
                    InvoiceStatus::PartiallyPaid => 'bg-warning-100 text-warning-800',
                    InvoiceStatus::Posted => 'bg-info-100 text-info-800',
                    InvoiceStatus::Void => 'bg-danger-100 text-danger-800',
                    default => 'bg-gray-100 text-gray-800',
                };
                $flagBadge = $invoice->isFlagged()
                    ? ' <span class="rounded bg-danger-100 px-1.5 py-0.5 text-xs font-semibold text-danger-800">FLAGGED</span>'
                    : '';

                $html .= '<tr class="border-b border-gray-100 align-top">'
                    .'<td class="px-2 py-2"><strong>'.e($invoice->number).'</strong>'.$flagBadge
                    .($invoice->order_id ? '<br><span class="text-xs text-gray-500">Order #'.e((string) $invoice->order_id).'</span>' : '')
                    .'</td>'
                    .'<td class="px-2 py-2">'.e($invoice->invoice_date?->format('d/m/Y') ?? '-')
                    .($invoice->due_date ? '<br><span class="text-xs text-gray-500">Due '.e($invoice->due_date->format('d/m/Y')).'</span>' : '')
                    .'</td>'
                    .'<td class="px-2 py-2 text-right">₦'.number_format((float) $invoice->total, 2).'</td>'
                    .'<td class="px-2 py-2 text-right">₦'.number_format((float) $invoice->amount_paid, 2).'</td>'
                    .'<td class="px-2 py-2 text-right">₦'.number_format((float) $invoice->balance, 2).'</td>'
                    .'<td class="px-2 py-2"><span class="rounded '.$statusClass.' px-2 py-0.5 text-xs font-semibold">'.e($statusLabel).'</span></td>'
                    .'</tr>';
            }

            $html .= '</tbody></table></div>';

            if ($compact && $invoices->count() > 5) {
                $html .= '<p class="text-xs text-gray-500">Showing latest 5 of '.$invoices->count().' invoices.</p>';
            }
        }

        if ($payments->isNotEmpty()) {
            $html .= '<div class="pt-1 text-xs font-semibold uppercase text-gray-500">Payments received</div>';
            $html .= '<ul class="space-y-1 text-sm">';

            foreach ($payments->take($compact ? 3 : 15) as $payment) {
                $allocated = $payment->allocations
                    ->map(fn ($allocation): string => $allocation->invoice?->number ?? 'Invoice #'.$allocation->invoice_id)
                    ->filter()
                    ->implode(', ');

                $html .= '<li class="flex flex-wrap items-center justify-between gap-2 rounded border border-gray-100 px-2 py-1.5">'
                    .'<span><strong>'.e($payment->number).'</strong> · '.e($payment->voucher_date?->format('d/m/Y') ?? '-')
                    .' · '.e($payment->payment_method ?? 'payment')
                    .($allocated !== '' ? ' · <span class="text-gray-500">'.$allocated.'</span>' : '')
                    .'</span>'
                    .'<span class="font-semibold">₦'.number_format((float) $payment->amount, 2).'</span>'
                    .'</li>';
            }

            $html .= '</ul>';
        }

        $html .= '</div>';

        return new HtmlString($html);
    }

    private static function statCard(string $label, string $value, string $valueClass): string
    {
        return '<div class="rounded-lg border border-gray-200 p-2">'
            .'<div class="text-xs uppercase text-gray-500 dark:text-gray-400">'.e($label).'</div>'
            .'<div class="font-semibold '.$valueClass.'">'.e($value).'</div>'
            .'</div>';
    }
}
