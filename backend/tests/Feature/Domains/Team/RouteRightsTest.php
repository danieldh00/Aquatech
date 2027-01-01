<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Team\Http\RequireRight;
use App\Domains\Team\Rights;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Routing\Router;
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
        'api/account/two-factor/recovery-codes' => 'own 2FA only',
        'api/account/microsoft' => 'own linked Microsoft account only',
        'api/address-lookup' => 'postcode lookup, no organisation data',
        'api/release' => 'only the release number the server runs, for the mobile app update check (Melding: TAK-0314)',
        'api/guides' => 'test instructions of the release, no organisation data (Melding: TAK-0401)',
        'api/search' => 'each result group checks its own right and module (Dashboard\GlobalSearch)',
        'api/tasks' => 'each task group checks its own right and module (Dashboard\OpenTasks)',
        'api/ai-connector/connections' => 'own connections; all of them only with beheer (checked in the controller)',
        'api/ai-connector/connections/{grant}' => 'own connection; another only with beheer (checked in the controller)',
        'api/ai-connector/requests/{pendingId}' => 'consent screen of the account itself (ConsentGate)',
        'api/mcp-download/{token}' => 'download tied to the account and organisation that made it',
        'api/document-chain' => 'asking needs the right of the document kind; each part checks its own right (Quotes\DocumentChain)',
    ];

    /** @var list<string> Writing methods an Inzien role may call: they compute an answer, or mark the news as read. */
    private const array VIEWER_MAY = [
        'POST api/articles/labels',
        'POST api/invoices/preview',
        'POST api/news/seen',
        'POST api/quotes/article-facts', 'POST api/quotes/installation-choices',
        'POST api/quotes/preview',
        'POST api/quotes/shipping-class',
        'POST api/website/figures/google/index', // asks Google again whether the pages are found
    ];

    /** @var list<string> DELETE routes for a part of a record, or for something of one's own. */
    private const array EDITOR_DELETES = [
        'api/admin/delivery-locations/{location}', 'api/admin/mail-templates/{key}', // back to the standard text
        'api/admin/system-update/request', // withdraws the own request
        'api/articles/{article}/documents/{document}',
        'api/articles/{article}/images/{image}',
        'api/articles/{article}/unstocked-variants/{variant}', // takes back "Niet voeren"; the article itself stays
        'api/inquiries/{inquiry}/lesson', // the lesson itself stays
        'api/plans/{plan}', // own plans; another's plan needs Volledig (PlanStore)
        'api/purchasing/orders/{order}/parcels/{parcel}', 'api/purchasing/orders/{order}/supplier-link', 'api/purchasing/shipment-documents/{document}',
        'api/quotes/installation-templates/{template}', 'api/quotes/templates/{template}',
        'api/sprinkler-library', // back to the standard list; needs instellingen too
        'api/webshop/order-drafts/{draft}',
        'api/website/connections/clarity', 'api/website/connections/google', // the key can be filled in again, the figures stay
        'api/website/settings/turnstile', // switches it off, the keys can be filled in again
        'api/workorders/{workOrder}/extras/{extra}', // own lines that are not at the office yet (WorkOrderExtras)
        'api/workorders/{workOrder}/hours/{entry}',
        'api/workorders/{workOrder}/materials/{entry}',
        'api/workorders/{workOrder}/photos/{photo}',
        'api/workorders/{workOrder}/share',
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
                    foreach (explode('|', $match[1]) as $key) {
                        $this->assertTrue(Rights::isDomain($key) || Rights::exists($key), $route->uri().': '.$key);
                    }
                }
            }
        }
    }

    /**
     * ADR 0168: an account with only Inzien everywhere cannot change anything: every writing route asks a right that
     * is above that level. The exceptions below only read or compute, or change something of the account itself.
     */
    public function test_a_view_only_role_passes_no_writing_route(): void
    {
        $viewer = [];
        foreach (array_keys(Rights::DOMAINS) as $domain) {
            $viewer[] = "$domain.inzien";
            $viewer[] = "mobiel.$domain";
        }
        foreach (array_keys(Rights::SENSITIVE) as $group) {
            $viewer[] = "gegevens.$group";
        }
        $open = [];
        foreach (self::routes() as $route) {
            $specs = self::rightsOf(app(Router::class)->gatherRouteMiddleware($route));
            foreach (array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) as $method) {
                $passes = $specs !== [] && array_all($specs, static fn (string $spec): bool => array_any(Rights::forRoute($spec, $method), static fn (string $key): bool => in_array($key, $viewer, true)));
                if ($passes) {
                    $open[] = $method.' '.$route->uri();
                }
            }
        }
        sort($open);

        $this->assertSame(self::VIEWER_MAY, $open);
    }

    /** Deleting a whole record is the level Volledig (or a right of its own); parts of a record follow Bewerken. */
    public function test_deleting_a_record_needs_more_than_edit(): void
    {
        $open = [];
        foreach (self::routes() as $route) {
            $specs = self::rightsOf(app(Router::class)->gatherRouteMiddleware($route));
            if (! in_array('DELETE', $route->methods(), true) || $specs === []) {
                continue;
            }
            $onlyEdit = array_all($specs, static fn (string $spec): bool => array_all(explode('|', $spec), static fn (string $part): bool => Rights::isDomain($part) || str_ends_with($part, '.inzien') || str_ends_with($part, '.bewerken')));
            if ($onlyEdit) {
                $open[] = $route->uri();
            }
        }
        sort($open);

        $this->assertSame(self::EDITOR_DELETES, $open);
    }

    /**
     * @param  array<mixed>  $middleware
     * @return list<string>
     */
    private static function rightsOf(array $middleware): array
    {
        $specs = [];
        foreach ($middleware as $item) {
            if (is_string($item) && preg_match('/^(?:right|'.preg_quote(RequireRight::class, '/').'):(.+)$/', $item, $match) === 1) {
                $specs[] = $match[1];
            }
        }

        return $specs;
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
