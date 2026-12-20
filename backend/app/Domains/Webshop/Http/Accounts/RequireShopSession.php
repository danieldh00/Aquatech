<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Webshop\Accounts\ShopSessions;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only with a valid shop session (header X-Shop-Session, ADR 0048); the account is the request
 * attribute `shop_user`. Only the shop itself runs it, in this process (Storefront/Forms/ShopAccountApi).
 */
final class RequireShopSession
{
    public function __construct(private readonly ShopSessions $sessions) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $this->sessions->userOf($request);
        if ($user === null) {
            return new JsonResponse(['message' => __('webshop.session_required'), 'code' => 'shop_session_required'], 401);
        }
        $request->attributes->set('shop_user', $user);

        return $next($request);
    }
}
