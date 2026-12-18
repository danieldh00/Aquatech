<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Http\Accounts\RequireShopSession;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs a shop account API controller (backend/app/Domains/Webshop/Http/Accounts) in this request, as the old storefront
 * called it over HTTP (hub/backend/src/webshop/api-shop-accounts.js), so a shop form handled by Laravel (Melding:
 * TAK-0184) gets exactly the API's answer: its validation, limits per visitor and per address, spam checks, audit and
 * mails. The call carries what the storefront sent: a JSON body, the visitor fingerprint (X-Shop-Visitor) and the
 * visitor's address, and for a signed-in call the shop session (X-Shop-Session). The client token check of the API is
 * left out (this is the shop itself); its bucket limit per visitor runs as on the API route.
 */
final class ShopAccountApi
{
    /**
     * Calls the controller and returns its status and JSON body.
     *
     * @param  Request  $visitor  The visitor's form request (address for limits and spam checks).
     * @param  string  $action  The API controller: an invokable class, or Class@method.
     * @param  array<string, mixed>  $body  The JSON body the storefront sent.
     * @param  array{0: string, 1: int, 2: int}  $bucket  The API route's ThrottleShopVisitors bucket: name, per visitor, per client.
     * @param  string|null  $session  The shop session for a signed-in call (RequireShopSession), or null.
     * @param  string  $method  The HTTP method the storefront used.
     * @param  array<string, string>  $parameters  The route parameters of the API address (e.g. the id of a project list).
     * @return array{status: int, data: array<string, mixed>}
     */
    public static function call(Request $visitor, string $action, array $body, array $bucket, ?string $session = null, string $method = 'POST', array $parameters = []): array
    {
        $server = [
            'REMOTE_ADDR' => (string) $visitor->ip(),
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SHOP_VISITOR' => self::fingerprint($visitor),
        ];
        if ($session !== null) {
            $server['HTTP_X_SHOP_SESSION'] = $session;
        }
        $call = Request::create('/api/shop/account', $method, [], [], [], $server, (string) json_encode($body));
        $previous = app('request');
        // A FormRequest of the controller is built from the container's current request.
        app()->instance('request', $call);
        try {
            $steps = [static fn (Request $request, \Closure $next): Response => app(ThrottleShopVisitors::class)->handle($request, $next, $bucket[0], (string) $bucket[1], (string) $bucket[2])];
            if ($session !== null) {
                $steps[] = static fn (Request $request, \Closure $next): Response => app(RequireShopSession::class)->handle($request, $next);
            }
            /** @var Response $response */
            $response = (new Pipeline(app()))->send($call)->through($steps)->then(static function (Request $request) use ($action, $parameters): Response {
                try {
                    $answer = app()->call(str_contains($action, '@') ? $action : $action.'@__invoke', $parameters);

                    return $answer instanceof Response ? $answer : new JsonResponse(null, 500);
                } catch (\Throwable $error) {
                    // As the API answered it: validation, an exception that renders itself, or a 500 (reported).
                    $handler = app(ExceptionHandler::class);
                    $handler->report($error);

                    return $handler->render($request, $error);
                }
            });
        } finally {
            app()->instance('request', $previous);
        }
        $data = json_decode((string) $response->getContent(), true);

        /** @var array<string, mixed> $body */
        $body = is_array($data) ? $data : [];

        return ['status' => $response->getStatusCode(), 'data' => $body];
    }

    /**
     * The visitor fingerprint the storefront sent as X-Shop-Visitor (shop-api.js visitorOf): its hash is what the API
     * counts (ShopFormInput::visitor).
     */
    public static function fingerprint(Request $visitor): string
    {
        return substr(hash('sha256', 'aquatech-shop-bezoeker:'.ShopFormInput::clientKey((string) $visitor->ip())), 0, 32);
    }

    /**
     * The API's message of a refusal, or the storefront's fallback (refusal in api-shop-accounts.js), with a status the
     * page can carry (400 when the API's status is not an error).
     *
     * @param  array{status: int, data: array<string, mixed>}  $answer
     * @return array{error: string, status: int}
     */
    public static function refusal(array $answer, string $fallback): array
    {
        $message = $answer['data']['message'] ?? null;

        return [
            'error' => is_scalar($message) && (string) $message !== '' ? (string) $message : $fallback,
            'status' => $answer['status'] >= 400 && $answer['status'] < 600 ? $answer['status'] : 400,
        ];
    }
}
