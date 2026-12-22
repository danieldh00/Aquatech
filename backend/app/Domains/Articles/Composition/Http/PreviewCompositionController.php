<?php

namespace App\Domains\Articles\Composition\Http;

use App\Domains\Articles\Composition\CompositionInput;
use App\Domains\Articles\Composition\Compositions;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/composition/preview: the prices per part and the totals of a composition that is being edited
 * (Melding: TAK-0373). Writes nothing; money is never calculated in the browser (ADR 0016).
 */
final class PreviewCompositionController
{
    public function __invoke(PreviewCompositionRequest $request, Compositions $compositions): JsonResponse
    {
        return new JsonResponse($compositions->overview(CompositionInput::parts($request) ?? [], $request->integer('composition_fixed_cents')));
    }
}
