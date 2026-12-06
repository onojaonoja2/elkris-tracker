<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

class PdfDownload
{
    public static function stream(mixed $pdf, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf->output();
        }, $filename, ['Content-Type' => 'application/pdf']);
    }
}
