<?php

namespace App\Domains\Website\SearchConsole;

use App\Domains\Website\Seo\AiFailed;
use App\Domains\Website\Seo\SeoSuggester;
use App\Domains\Website\Seo\SuggestRequest;
use Illuminate\Http\JsonResponse;

/** What people searched for when Google showed a page, in the form of that page, and a proposal of AI that answers it better. */
final readonly class SearchesController
{
    public function __construct(private PageSearches $searches) {}

    /** GET /api/website/searches/{kind}/{item}: after the form itself, because Google can take a few seconds. */
    public function show(string $kind, string $item): JsonResponse
    {
        return new JsonResponse(['searches' => $this->searches->card("{$kind}:{$item}")]);
    }

    /** POST /api/website/searches/{kind}/{item}/suggest: nothing is saved. */
    public function suggest(SuggestRequest $request, SeoSuggester $suggester, string $kind, string $item): JsonResponse
    {
        $found = $this->searches->forAi("{$kind}:{$item}", $request->string('search')->toString());
        if ($found === []) {
            throw new AiFailed('Google noemt nog geen zoekopdrachten voor deze pagina.');
        }

        return new JsonResponse($suggester->forSearches("{$kind}:{$item}", $found, $request->boolean('again')));
    }
}
