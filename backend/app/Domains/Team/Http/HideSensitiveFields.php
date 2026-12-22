<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\SensitiveData;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Api middleware: leaves cost prices, margins, sales amounts and customer contact details out of every JSON answer for a
 * user without the matching right `gegevens.<group>` (ADR 0168). One place for all endpoints, so a new controller
 * cannot forget it. Files (Excel, PDF) and MCP answers use SensitiveData themselves.
 */
final class HideSensitiveFields
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = $request->user();
        if (! $response instanceof JsonResponse || ! $user instanceof User) {
            return $response;
        }
        $hidden = SensitiveData::hiddenFields($user, $request->route()?->getName() ?? '');
        if ($hidden !== []) {
            // Decoded as objects, so an empty object stays {} instead of [].
            $response->setData(SensitiveData::strip($response->getData(), $hidden));
        }

        return $response;
    }
}
