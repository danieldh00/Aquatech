<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\DocumentLayout;
use Illuminate\Http\JsonResponse;

/** Beheer > Documentopmaak: the layout as it applies, completed with the defaults. */
final class ShowDocumentLayoutController
{
    public function __invoke(DocumentLayout $layout): JsonResponse
    {
        return new JsonResponse(['data' => $layout->get(), 'defaults' => DocumentLayout::DEFAULTS]);
    }
}
