<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The PDF of a quote.
 */
final class QuotePdfController
{
    public function __invoke(Request $request, Quote $quote, QuoteBook $book, QuotePdf $pdf): Response
    {
        QuoteAccess::check($request, $quote);

        return self::response($pdf, $book->fresh($quote->id));
    }

    public static function response(QuotePdf $pdf, Quote $quote): Response
    {
        return new Response($pdf->render($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.QuotePdf::fileName($quote).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
