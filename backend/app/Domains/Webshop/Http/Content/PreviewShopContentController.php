<?php

namespace App\Domains\Webshop\Http\Content;

use App\Domains\Webshop\Storefront\Models\ContentPreview;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/webshop/content/preview: the view model of a page that is being edited, for the live page (ADR 0177). Nothing
 * is stored.
 */
final class PreviewShopContentController
{
    public function __invoke(PreviewShopContentRequest $request, ContentPreview $preview): JsonResponse
    {
        $fields = $request->fields();

        return new JsonResponse(
            $request->string('part')->value() === 'home' ? $preview->home($fields) : $preview->page(strtolower($request->string('slug')->value()), $fields),
            200,
            ['Cache-Control' => 'no-store'],
        );
    }
}
