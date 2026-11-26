<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PaymentVoucher;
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
