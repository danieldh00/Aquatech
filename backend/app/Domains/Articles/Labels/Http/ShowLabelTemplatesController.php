<?php

namespace App\Domains\Articles\Labels\Http;

use App\Domains\Articles\Labels\LabelTemplates;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/articles/label-templates: the label templates and the default one (right `voorraad`).
 */
final class ShowLabelTemplatesController
{
    public function __invoke(LabelTemplates $templates): JsonResponse
    {
        return new JsonResponse($templates->config());
    }
}
