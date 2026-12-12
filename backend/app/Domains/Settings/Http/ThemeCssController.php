<?php

namespace App\Domains\Settings\Http;

use App\Domains\Settings\Theme;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The colour theme as a stylesheet after huisstijl.css (the CSP allows no inline style). Public, because the sign-in
 * page has the colours too. Empty for the default theme. The browser revalidates with the ETag on every load, so a
 * new theme shows at the next page load and an unchanged one costs a 304.
 */
final class ThemeCssController
{
    public function __invoke(Request $request, Theme $theme): Response
    {
        $css = $theme->css();
        $response = new Response($css, 200, ['Content-Type' => 'text/css; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEtag(hash('sha256', $css));
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-cache');
        $response->isNotModified($request);

        return $response;
    }
}
