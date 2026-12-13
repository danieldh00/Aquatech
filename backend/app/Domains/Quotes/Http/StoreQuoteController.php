<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteBook;
use Illuminate\Http\JsonResponse;

/**
 * A new quote with a fresh number; the owner is the staff member who makes it.
 */
final class StoreQuoteController
{
    public function __invoke(SaveQuoteRequest $request, QuoteBook $book, QuoteAccess $access, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $quote = $book->create($request->draft(), $user->id);
        $audit->record('offerte_aangemaakt', $user->id, ['quote' => $quote->id, 'number' => $quote->number]);

        return new JsonResponse($access->payload($quote->id), 201);
    }
}
