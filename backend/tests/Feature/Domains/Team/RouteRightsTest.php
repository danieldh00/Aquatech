<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Team\Http\RequireRight;
use App\Domains\Team\Rights;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every signed-in API route checks a right on the server (ADR 0020, as `requireRight` in the old app), unless it is on
 * the short list below of routes that every signed-in account may use and that limit what they show themselves.
 * A new route without `right:<key>` fails here until it gets a right or a reason on this list.
 */
final class RouteRightsTest extends TestCase
{
    /**
     * Signed-in routes without a right of their own, with why that is safe.
     *
     * @var array<string, string>
     */
    private const array WITHOUT_RIGHT = [
        'api/me' => 'own account and the flags of the session',
        'api/account/profile' => 'own profile only',
        'api/account/sessions/end-others' => 'own sessions only',
        'api/account/two-factor/disable' => 'own 2FA only',
        'api/address-lookup' => 'postcode lookup, no organisation data',
        'api/release' => 'only the release number the server runs, for the mobile app update check (Melding: TAK-0314)',
        'api/news' => 'filters on the audience of the account; writing needs right nieuws',
        'api/news/seen' => 'own read marker only',
        'api/search' => 'each result group checks its own right and module (Dashboard\GlobalSearch)',
        'api/tasks' => 'each task group checks its own right and module (Dashboard\OpenTasks)',
        'api/ai-connector/connections' => 'own connections; all of them only with beheer (checked in the controller)',
        'api/ai-connector/connections/{grant}' => 'own connection; another only with beheer (checked in the controller)',
        'api/ai-connector/requests/{pendingId}' => 'consent screen of the account itself (ConsentGate)',
        'api/mcp-download/{token}' => 'download tied to the account and organisation that made it',
        'api/document-chain' => 'asking needs the right of the document kind; each part checks its own right (Quotes\DocumentChain)',
    ];

    public function test_every_signed_in_route_checks_a_right_or_is_on_the_list(): void
    {
        $missing = [];
        foreach (self::routes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array('auth:sanctum', $middleware, true) || self::hasRight($middleware)) {
                continue;
            }
            if (! array_key_exists($route->uri(), self::WITHOUT_RIGHT)) {
                $missing[] = implode('|', $route->methods()).' '.$route->uri();
            }
        }

        $this->assertSame([], $missing, 'Signed-in routes without right:<key>');
    }

    public function test_every_right_on_a_route_exists(): void
    {
        foreach (self::routes() as $route) {
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && preg_match('/^(?:right|'.preg_quote(RequireRight::class, '/').'):(.+)$/', $middleware, $match) === 1) {
                    $this->assertTrue(Rights::exists($match[1]), $route->uri().': '.$match[1]);
                }
            }
        }
    }

    /**
     * @return list<RouteDefinition>
     */
    private static function routes(): array
    {
        return array_values(Route::getRoutes()->getRoutes());
    }

    /**
     * @param  array<mixed>  $middleware
     */
    private static function hasRight(array $middleware): bool
    {
        foreach ($middleware as $item) {
            if (is_string($item) && (str_starts_with($item, 'right:') || str_starts_with($item, RequireRight::class.':'))) {
                return true;
            }
        }

        return false;
    }
}
