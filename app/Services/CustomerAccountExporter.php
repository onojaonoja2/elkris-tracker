<?php

namespace App\Services;

use App\Models\Customer;
use App\Support\PdfDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerAccountExporter
{
    public static function pdf(Customer $customer): StreamedResponse
    {
        $summary = CustomerAccountService::summary($customer);
        $generatedAt = now();

        $pdf = Pdf::loadView('pdf.customer-account', [
            'customer' => $customer,
            'summary' => $summary,
            'generatedAt' => $generatedAt,
        ])->setPaper('a4');

        return PdfDownload::stream(
            $pdf,
            "customer-account-{$customer->id}-{$generatedAt->format('Ymd')}.pdf",
        );
    }

    public static function xlsx(Customer $customer): StreamedResponse
    {
        $summary = CustomerAccountService::summary($customer);
        $generatedAt = now();

        return response()->streamDownload(function () use ($customer, $summary, $generatedAt): void {
            $path = tempnam(sys_get_temp_dir(), 'customer_account_').'.xlsx';
            $writer = new Writer;
            $writer->openToFile($path);

            $writer->addRow(Row::fromValues(['Elkris Bio-Health Foods Nig Ltd']));
            $writer->addRow(Row::fromValues(['Customer Account']));
            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Customer ID', $customer->id]));
            $writer->addRow(Row::fromValues(['Customer', $customer->customer_name]));
            $writer->addRow(Row::fromValues(['Phone', $customer->phone_number ?? 'N/A']));
            $writer->addRow(Row::fromValues(['Address', $customer->address ?? 'N/A']));
            $writer->addRow(Row::fromValues(['City', $customer->city ?? 'N/A']));
            $writer->addRow(Row::fromValues(['State', $customer->state ?? 'N/A']));
            $writer->addRow(Row::fromValues(['Generated At', $generatedAt->format('d/m/Y H:i')]));
            $writer->addRow(Row::fromValues([]));

            $writer->addRow(Row::fromValues(['Account Summary']));
            $writer->addRow(Row::fromValues(['Invoiced', $summary['total_invoiced']]));
            $writer->addRow(Row::fromValues(['Paid', $summary['total_paid']]));
            $writer->addRow(Row::fromValues(['Pending', $summary['total_pending']]));
            $writer->addRow(Row::fromValues(['Overdue', $summary['overdue_amount']]));
            $writer->addRow(Row::fromValues(['Credits', $summary['total_credited']]));
            $writer->addRow(Row::fromValues(['Draft Invoices (excluded from cards)', $summary['draft_invoice_count']]));
            $writer->addRow(Row::fromValues(['Draft Invoice Total (excluded from cards)', $summary['draft_total']]));
            $writer->addRow(Row::fromValues([]));

            $writer->addRow(Row::fromValues(['Invoices']));
            $writer->addRow(Row::fromValues([
                'Invoice #',
                'Order #',
                'Invoice Date',
                'Due Date',
                'Total',
                'Paid',
                'Pending',
                'Status',
                'Flag',
                'Notes',
            ]));

            foreach ($summary['invoices'] as $invoice) {
                $flag = $invoice->isFlagged()
                    ? 'Flagged'
                    : ($invoice->flag_resolved_at ? 'Resolved' : '—');

                $writer->addRow(Row::fromValues([
                    $invoice->number,
                    $invoice->order_id ?? '',
                    $invoice->invoice_date?->format('d/m/Y') ?? '',
                    $invoice->due_date?->format('d/m/Y') ?? '',
                    (float) $invoice->total,
                    (float) $invoice->amount_paid,
                    (float) $invoice->balance,
                    $invoice->status->getLabel(),
                    $flag,
                    $invoice->notes ?? '',
                ]));
            }

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Payments Received']));
            $writer->addRow(Row::fromValues([
                'Voucher #',
                'Date',
                'Method',
                'Reference',
                'Allocated Invoice(s)',
                'Amount',
                'Status',
            ]));

            if ($summary['payments']->isEmpty()) {
                $writer->addRow(Row::fromValues(['No payments recorded.']));
            } else {
                foreach ($summary['payments'] as $payment) {
                    $allocated = $payment->allocations
                        ->map(fn ($allocation): string => $allocation->invoice?->number ?? 'Invoice #'.$allocation->invoice_id)
                        ->implode(', ');

                    $writer->addRow(Row::fromValues([
                        $payment->number,
                        $payment->voucher_date?->format('d/m/Y') ?? '',
                        $payment->payment_method ?? '',
                        $payment->reference ?? '',
                        $allocated,
                        (float) $payment->amount,
                        $payment->status?->getLabel() ?? '',
                    ]));
                }
            }

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues(['Credit Notes']));
            $writer->addRow(Row::fromValues([
                'Credit Note #',
                'Date',
                'Invoice #',
                'Reason',
                'Total',
                'Status',
            ]));

            if ($summary['credit_notes']->isEmpty()) {
                $writer->addRow(Row::fromValues(['No credit notes recorded.']));
            } else {
                foreach ($summary['credit_notes'] as $creditNote) {
                    $writer->addRow(Row::fromValues([
                        $creditNote->number,
                        $creditNote->credit_note_date?->format('d/m/Y') ?? '',
                        $creditNote->invoice?->number ?? '',
                        $creditNote->reason ?? '',
                        (float) $creditNote->total,
                        $creditNote->status?->getLabel() ?? '',
                    ]));
                }
            }

            $writer->addRow(Row::fromValues([]));
            $writer->addRow(Row::fromValues([
                'Notes',
                'Draft and void invoices are listed for reference but excluded from the Invoiced, Paid, Pending and Overdue cards. Paid represents posted payments applied to issued invoices.',
            ]));

            $writer->close();

            readfile($path);
            unlink($path);
        }, "customer-account-{$customer->id}-{$generatedAt->format('Ymd')}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
