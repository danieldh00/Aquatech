<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\SpecDrafts;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/{article}/specs/drafts: accepts the AI specifications that wait for a check (they move to the
 * specifications and show in the shop) or rejects them (Melding: TAK-0311, S-04). Without names it takes all drafts.
 */
final class DecideSpecDraftsController
{
    public function __invoke(DecideSpecDraftsRequest $request, Article $article, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $result = SpecDrafts::decide($article, $request->isAccept(), $request->names());
        $audit->record($request->isAccept() ? 'articles.spec_drafts_accepted' : 'articles.spec_drafts_rejected', $user->id, ['article' => $article->code, ...$result]);

        return new JsonResponse([...$result, 'specifications' => $article->specifications, 'drafts' => $article->specifications_draft], 200, ['Cache-Control' => 'no-store']);
    }
}
