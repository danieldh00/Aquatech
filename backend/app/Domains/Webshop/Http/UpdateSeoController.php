<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\SeoSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/seo: opens the shop for search engines or closes it again (ADR 0123). Indexing only works with a
 * web address of the shop; until go-live it stays off.
 */
final class UpdateSeoController
{
    public function __invoke(UpdateSeoRequest $request, SeoSettings $seo, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $indexing = $request->boolean('indexing');
        $seo->save($indexing);
        $audit->record('webshop.seo_updated', $actor->id, ['indexing' => $indexing]);

        return new JsonResponse(['seo' => ['indexing' => $indexing]]);
    }
}
