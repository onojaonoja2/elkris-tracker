<?php

namespace App\Services;

use App\Models\DeliveryNote;
use App\Support\PdfDownload;
use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliveryNoteExporter
{
    public static function download(DeliveryNote $deliveryNote): StreamedResponse
    {
        $deliveryNote->loadMissing([
            'order.customer',
            'order.products',
            'warehouse',
            'customer',
            'issuer',
        ]);

        $pdf = Pdf::loadView('pdf.order-delivery-note', [
            'deliveryNote' => $deliveryNote,
            'generatedAt' => now(),
        ])->setPaper('a4');

        return PdfDownload::stream($pdf, 'delivery-note-'.$deliveryNote->number.'.pdf');
    }
}
