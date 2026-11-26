<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\GoodsReceiptNote;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
use App\Models\PurchaseOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class FinanceDocumentExporter
{
    public static function invoice(Invoice $invoice): Response
    {
        $invoice->loadMissing(['customer', 'lines']);

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download('invoice-'.$invoice->number.'.pdf');
    }

    public static function creditNote(CreditNote $creditNote): Response
    {
        $creditNote->loadMissing(['customer', 'invoice', 'lines']);

        return Pdf::loadView('pdf.credit-note', [
            'creditNote' => $creditNote,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download('credit-note-'.$creditNote->number.'.pdf');
    }

    public static function purchaseOrder(PurchaseOrder $order): Response
    {
        $order->loadMissing(['supplier', 'items', 'warehouse', 'requisition']);

        return Pdf::loadView('pdf.purchase-order', [
            'order' => $order,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download('purchase-order-'.$order->number.'.pdf');
    }

    public static function goodsReceiptNote(GoodsReceiptNote $receipt): Response
    {
        $receipt->loadMissing(['supplier', 'items.productType', 'warehouse', 'purchaseOrder', 'receiver']);

        return Pdf::loadView('pdf.goods-receipt-note', [
            'receipt' => $receipt,
            'generatedAt' => now(),
        ])
            ->setPaper('a4')
            ->download('grn-'.$receipt->number.'.pdf');
    }

    public static function voucher(PaymentVoucher $voucher): Response
    {
        $voucher->loadMissing(['bankAccount', 'allocations.invoice', 'creator']);

        return Pdf::loadView('pdf.payment-voucher', [
            'voucher' => $voucher,
            'generatedAt' => now(),
        ])
            ->setPaper('a5')
            ->download(strtolower($voucher->type->shortLabel()).'-voucher-'.$voucher->number.'.pdf');
    }
}
