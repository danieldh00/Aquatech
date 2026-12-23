<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\DocumentLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Beheer > Documentopmaak: the layout of Handel or Installatie as it applies, completed with the defaults. */
final class ShowDocumentLayoutController
{
    public function __invoke(Request $request, DocumentLayout $layout): JsonResponse
    {
        return self::answer($layout, self::kind($request));
    }

    public static function answer(DocumentLayout $layout, string $kind): JsonResponse
    {
        return new JsonResponse(['data' => $layout->get($kind), 'defaults' => DocumentLayout::defaults($kind)]);
    }

    public static function kind(Request $request): string
    {
        return $request->query('kind') === DocumentLayout::INSTALLATION ? DocumentLayout::INSTALLATION : DocumentLayout::TRADE;
    }
}
