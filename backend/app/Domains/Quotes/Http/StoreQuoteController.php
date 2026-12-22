<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteBook;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;

/**
 * A new quote with a fresh number; the owner is the staff member who makes it. With an `Idempotency-Key` a repeated
 * request (retry over a slow connection) returns the first quote instead of a second one (Melding: TAK-0147).
 */
final class StoreQuoteController
{
    public function __invoke(SaveQuoteRequest $request, QuoteBook $book, QuoteAccess $access, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $draft = $request->draft();

        return Idempotency::once($request, 'quotes.store', $user->id, hash('sha256', (string) json_encode($draft)), function () use ($book, $draft, $user, $audit, $access): JsonResponse {
            $quote = $book->create($draft, $user->id);
            $audit->record('offerte_aangemaakt', $user->id, ['quote' => $quote->id, 'number' => $quote->number]);

            return new JsonResponse($access->payload($quote->id, $user), 201);
        });
    }
}
