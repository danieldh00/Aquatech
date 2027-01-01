<?php

namespace App\Domains\Website\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Ssr\SsrErrorType;
use Inertia\Ssr\SsrRenderFailed;
use Symfony\Component\HttpFoundation\Response;

/**
 * Watches the server that renders the pages of the website. Without it the browser renders them, so the site keeps working, but nobody
 * would notice: a failure goes in the log. When it does not answer, the next pages do not wait for it for a moment. Only on the website: a
 * page of the shop cannot do without that server.
 */
final class WatchRenderer
{
    /** Seconds without asking it, after it did not answer. */
    private const int PAUSE = 10;

    /** Seconds for one page, that normally takes a few hundredths of one. Without a limit a renderer that hangs holds every worker of PHP. */
    private const int TIMEOUT = 4;

    public function handle(Request $request, Closure $next): Response
    {
        config(['inertia.ssr.timeout' => self::TIMEOUT]);
        Event::listen(SsrRenderFailed::class, static function (SsrRenderFailed $failed): void {
            Log::error('A page of the website was not rendered on the server.', [
                'page' => $failed->component(),
                'type' => $failed->type->value,
                'error' => Str::limit($failed->error, 300),
            ]);
            if ($failed->type === SsrErrorType::Connection) {
                rescue(static fn (): bool => Cache::store('website')->put(self::key(), true, self::PAUSE), report: false);
            }
        });
        Inertia::disableSsr(static fn (): bool => ! config()->boolean('inertia.ssr.enabled') || Cache::store('website')->has(self::key()));

        /** @var Response */
        return $next($request);
    }

    /** Per release: during an update each has a renderer of its own. */
    private static function key(): string
    {
        return 'renderer-pause.'.config()->string('app.version');
    }
}
