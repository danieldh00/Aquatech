<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemJudgement;
use App\Domains\Articles\SubItems\SubItemSheet;
use Illuminate\Http\JsonResponse;

/** Says per row of the Subartikelen list what saving would do; changes nothing (Melding: TAK-0643). */
final class CheckSubItemRowsController
{
    public function __invoke(SubItemRowsRequest $request, Article $article): JsonResponse
    {
        $judgements = (new SubItemSheet($article))->judge($request->subItemRows());

        return new JsonResponse(['rows' => array_map(static fn (SubItemJudgement $judgement): array => $judgement->toArray(), $judgements)]);
    }
}
