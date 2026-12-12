<?php

namespace App\Domains\StockCounts\Http;

use Illuminate\Http\Response;

/**
 * A PDF as a download: never cached and never kept by an intermediary.
 */
final class CountPdfResponse
{
    public static function make(string $pdf, string $fileName): Response
    {
        $safe = preg_replace('/[^\w .()-]/', '', $fileName) ?? 'telling.pdf';

        return new Response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$safe.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
