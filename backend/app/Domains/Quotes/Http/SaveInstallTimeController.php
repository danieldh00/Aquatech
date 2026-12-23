<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Articles\InstallationTimes;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PUT /api/quotes/article-times/{article}: the time typed on a quote as the default of the article (Melding: TAK-0362).
 * Without `replace` only when the article has no time yet; `saved` tells whether it became the default.
 */
final class SaveInstallTimeController
{
    public function __invoke(SaveInstallTimeRequest $request, string $article, InstallationTimes $times): JsonResponse
    {
        $saved = $times->save($article, $request->integer('minutes_hundredths'), $request->boolean('replace'), QuoteAccess::user($request)->id);
        if ($saved === null) {
            throw new NotFoundHttpException;
        }

        return new JsonResponse(['saved' => $saved]);
    }
}
