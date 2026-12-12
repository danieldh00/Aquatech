<?php

namespace App\Domains\Orderpick\Http;

use Illuminate\Http\Response;

/**
 * A PDF shown in the browser (packing slip, label): never cached and never kept by an intermediary.
 */
final class PdfResponse
{
    public static function make(string $pdf, string $fileName): Response
    {
        $safe = preg_replace('/[^\w .()-]/', '', $fileName) ?? 'document.pdf';

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$safe.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
