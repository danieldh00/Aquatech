<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The freight rule of an article (also an article group) or a category, with the rule that applies in the end.
 */
final class ShowFreightRuleController
{
    public function __invoke(Request $request, string $subject, FreightRules $rules): JsonResponse
    {
        $kind = FreightRuleRequest::kindOf($request);

        return new JsonResponse($rules->view($kind, $subject) ?? throw new NotFoundHttpException($kind === FreightRules::ARTICLE ? 'Artikel niet gevonden.' : 'Categorie niet gevonden.'));
    }
}
