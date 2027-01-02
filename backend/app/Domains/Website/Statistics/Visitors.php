<?php

namespace App\Domains\Website\Statistics;

use App\Domains\Website\Support\VisitorNetwork;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** Whether what a browser tells about its visit counts: not from bots, other sites or the company itself, and not without end. */
final readonly class Visitors
{
    private const string BOTS = '/bot|crawl|spider|slurp|headless|lighthouse|preview|monitor|python|curl|wget/i';

    public function __construct(private OwnAddresses $own) {}

    /** @param  int  $most  In a minute from one visitor. */
    public function counts(Request $request, string $limit, int $most): bool
    {
        $agent = (string) $request->userAgent();

        return ! $request->collect()->contains(static fn (mixed $sent): bool => is_array($sent)) // The scripts of the site only send texts.
            && $agent !== '' && preg_match(self::BOTS, $agent) !== 1
            // Another site must not count for this one. Old browsers do not send the header.
            && $request->headers->get('Sec-Fetch-Site', 'same-origin') === 'same-origin'
            && ! $this->own->contains($request->ip())
            && RateLimiter::attempt("{$limit}:".VisitorNetwork::of($request), $most, static fn (): bool => true);
    }
}
