<?php

namespace App\Domains\Backups\Http;

use App\Support\Tenancy\Tenant;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `single-organisation`: host-level back-up steps (back-up now, restore test, uploads, Drive fetch,
 * full restore, opening a restore source, the schedule) act on the whole database, not on one organisation. That is
 * only safe while there is exactly one organisation (ADR 0011, ADR 0156). As soon as a second organisation exists these
 * steps answer 403 `platform_only` until a platform-level role is designed; per-record restore stays tenant-filtered.
 */
final class RequireSingleOrganisation
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Tenant::query()->count() !== 1) {
            return new JsonResponse([
                'message' => 'Dit kan alleen zolang er één organisatie is: het raakt de hele database.',
                'code' => 'platform_only',
            ], 403);
        }

        return $next($request);
    }
}
