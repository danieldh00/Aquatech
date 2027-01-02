<?php

namespace App\Domains\Website\Pages;

use App\Domains\Website\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** A page that is not online yet, as visitors would get it. Only with a link that the Hub made, which works for an hour. */
final class DraftController
{
    public function __invoke(Request $request, DatabasePages $site, string $page): Response
    {
        abort_unless(Str::isUuid($page), 404);
        $shown = $site->of(Page::withDrafts()->where('is_draft', true)->findOrFail($page));
        $response = Inertia::render($shown->component, [
            ...$shown->props,
            'seo' => [...$shown->seo, 'canonical' => $request->url()],
            'footer' => $shown->footer,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Referrer-Policy', 'no-referrer'); // the address is the key

        return $response;
    }
}
