<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\Installation\InstallationChoices;
use Illuminate\Http\JsonResponse;

/** POST /api/quotes/installation-choices: the articles to choose from per choice field of a template (Melding: TAK-0367). */
final class InstallationChoicesController
{
    public function __invoke(InstallationChoicesRequest $request, InstallationChoices $choices): JsonResponse
    {
        return new JsonResponse(['data' => $choices->options($request->choices(), $request->timeChoice(), $request->customerId())]);
    }
}
