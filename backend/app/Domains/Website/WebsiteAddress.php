<?php

namespace App\Domains\Website;

use Illuminate\Http\Request;

/** Whether a request is for the website and not for the Hub or the shop: the name in the address decides (ADR 0196). */
final class WebsiteAddress
{
    /** @return list<string> The names on which the website shows; none: this Hub does not show it. */
    public static function hosts(): array
    {
        return array_values(array_filter(config()->array('website.hosts'), is_string(...)));
    }

    public static function is(Request $request): bool
    {
        return in_array($request->getHost(), self::hosts(), true);
    }

    /** Where visitors see the website of this Hub; null when it does not show it. */
    public static function site(): ?string
    {
        $host = self::hosts()[0] ?? null;

        return $host === null ? null : "https://{$host}";
    }

    /** Whether visitors of the real site come here, and not only people who try it out. */
    public static function isLive(): bool
    {
        return array_any(config()->array('website.real_hosts'), static fn (mixed $host): bool => in_array($host, self::hosts(), true));
    }

    /** The real site; any other address is for trying out. */
    public static function isReal(Request $request): bool
    {
        return in_array($request->getHost(), config()->array('website.real_hosts'), true);
    }
}
