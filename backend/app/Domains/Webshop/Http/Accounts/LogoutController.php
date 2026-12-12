<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Ends the shop session of this request (ADR 0048).
 */
final class LogoutController
{
    public function __invoke(Request $request, ShopSessions $sessions, AuditLog $audit): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        $sessions->end($request);
        $audit->record('webshop.logged_out', $user instanceof User ? $user->id : null, []);

        return new JsonResponse(null, 204);
    }
}
