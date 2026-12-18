<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\GoodsReceiptNote;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\PurchaseOrder;
use App\Support\PdfDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceDocumentExporter
{
    public static function invoice(Invoice $invoice): StreamedResponse
    {
        $invoice->loadMissing(['customer', 'lines']);

        $pdf = Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'generatedAt' => now(),
            'branding' => [
                'logo' => InvoiceSettingsService::logoDataUri(),
                'defaultNumber' => InvoiceSettingsService::defaultNumber(),
                'office' => InvoiceSettingsService::officeForInvoice($invoice),
            ],
        ])->setPaper('a4');

        return PdfDownload::stream($pdf, 'invoice-'.$invoice->number.'.pdf');
    }

    public static function creditNote(CreditNote $creditNote): StreamedResponse
    {
        $creditNote->loadMissing(['customer', 'invoice', 'lines']);

        $pdf = Pdf::loadView('pdf.credit-note', [
            'creditNote' => $creditNote,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return PdfDownload::stream($pdf, 'credit-note-'.$creditNote->number.'.pdf');
    }

    public static function purchaseOrder(PurchaseOrder $order): StreamedResponse
    {
        $order->loadMissing(['supplier', 'items', 'warehouse', 'requisition']);

        $pdf = Pdf::loadView('pdf.purchase-order', [
            'order' => $order,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return PdfDownload::stream($pdf, 'purchase-order-'.$order->number.'.pdf');
    }

    public static function goodsReceiptNote(GoodsReceiptNote $receipt): StreamedResponse
    {
        $receipt->loadMissing(['supplier', 'items.productType', 'warehouse', 'purchaseOrder', 'receiver']);

        $pdf = Pdf::loadView('pdf.goods-receipt-note', [
            'receipt' => $receipt,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return PdfDownload::stream($pdf, 'grn-'.$receipt->number.'.pdf');
    }

    public static function voucher(PaymentVoucher $voucher): StreamedResponse
    {
        $voucher->loadMissing(['bankAccount', 'allocations.invoice', 'creator']);

        $pdf = Pdf::loadView('pdf.payment-voucher', [
            'voucher' => $voucher,
            'generatedAt' => now(),
        ])->setPaper('a5');

        return PdfDownload::stream(
            $pdf,
            strtolower($voucher->type->shortLabel()).'-voucher-'.$voucher->number.'.pdf',
        );
    }
}
