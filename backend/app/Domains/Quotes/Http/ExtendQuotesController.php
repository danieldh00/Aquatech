<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteFlow;
use Illuminate\Http\JsonResponse;

/**
 * "Geldigheid verlengen" for the ticked quotes (Melding: TAK-0541). A quote the user may not see is skipped without a
 * word about it; one that was answered already is named in the answer.
 */
final class ExtendQuotesController
{
    public function __invoke(ExtendQuotesRequest $request, QuoteFlow $flow): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $query = Quote::query()->alive()->select(['id', 'number'])->whereKey($request->ids())->orderBy('id');
        if (! QuoteAccess::seesAll($user)) {
            $query->where('owner_id', $user->id);
        }
        $extended = 0;
        $skipped = [];
        foreach ($query->get() as $quote) {
            if ($flow->extend($quote, $user)) {
                $extended++;
            } else {
                $skipped[] = $quote->number;
            }
        }

        return new JsonResponse(['extended' => $extended, 'skipped' => $skipped]);
    }
}
