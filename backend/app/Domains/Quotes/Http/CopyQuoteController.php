<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A new concept with the content of a quote; the copy belongs to the staff member who makes it.
 */
final class CopyQuoteController
{
    public function __invoke(Request $request, Quote $quote, QuoteBook $book, QuoteAccess $access, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::check($request, $quote);
        $copy = $book->copy($quote, $user->id);
        $audit->record('offerte_gekopieerd', $user->id, ['quote' => $copy->id, 'number' => $copy->number, 'from' => $quote->number]);

        return new JsonResponse($access->payload($copy->id, $user), 201);
    }
}
