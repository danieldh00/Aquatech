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

    /**
     * The API routes that work without a sign-in, with what guards them instead. A new public route fails the test below
     * until somebody puts it here on purpose (Melding: TAK-0652).
     *
     * @var array<string, string>
     */
    private const array PUBLIC = [
        'GET api/auth/microsoft' => 'whether the button is there',
        'GET api/backups/files/{name}' => 'own token (RequireBackupPullToken)',
        'GET api/backups/latest' => 'own token (RequireBackupPullToken)',
        'GET api/health' => 'own token (RequireHealthToken)',
        'GET api/health/logs' => 'own token (RequireHealthToken)',
        'GET api/mail-logo/{hash}.png' => 'the logo in a mail',
        'GET api/oauth/authorization-server' => 'public description of the AI connection',
        'GET api/oauth/authorize' => 'sends the browser to the consent screen, which needs a sign-in',
        'GET api/oauth/protected-resource' => 'public description of the AI connection',
        'GET api/public/appointment' => 'token of the link',
        'GET api/public/drawing' => 'token of the submitted drawing',
        'GET api/public/invoices/{invoice}/pay/{signature}' => 'signature of the link',
        'GET api/public/planner-catalog' => 'articles of the public planner, without prices',
        'GET api/public/quote' => 'token of the link',
        'GET api/public/quote/pdf' => 'token of the link',
        'GET api/public/quote/terms' => 'token of the link',
        'GET api/public/tracking' => 'token of the link for the supplier',
        'GET api/setup' => 'whether the first account has to be made',
        'GET api/status' => 'only that the API runs',
        'GET api/theme.css' => 'the colours of the app',
        'GET|PUT|PATCH|DELETE api/mcp' => 'answers only that the method does not exist',
        'POST api/auth/login' => 'is the sign-in',
        'POST api/auth/microsoft' => 'starts the sign-in',
        'POST api/auth/microsoft/complete' => 'is the sign-in',
        'POST api/auth/two-factor-challenge' => 'second step of the sign-in',
        'POST api/backups/copy-result' => 'own token (RequireBackupPullToken)',
        'POST api/backups/restore-test-result' => 'own token (RequireBackupPullToken)',
        'POST api/mcp' => 'token of the AI connection (AuthenticateConnectorToken)',
        'POST api/oauth/register' => 'an AI app makes itself known; gives no access',
        'POST api/oauth/revoke' => 'the token is the proof',
        'POST api/oauth/token' => 'the code or token is the proof',
        'POST api/public/appointment/respond' => 'token of the link',
        'POST api/public/drawing' => 'hand in a drawing',
        'POST api/public/invoice-payment/{invoice}/webhook' => 'Mollie; the payment is fetched from Mollie itself',
        'POST api/public/invoices/{invoice}/payments' => 'Mollie; the payment is fetched from Mollie itself',
        'POST api/public/quote/preview' => 'token of the link',
        'POST api/public/quote/renewal' => 'token of the link',
        'POST api/public/quote/respond' => 'token of the link',
        'POST api/public/tracking' => 'token of the link for the supplier',
        'POST api/public/webshop/payments/{order}' => 'Mollie; the payment is fetched from Mollie itself',
        'POST api/setup' => 'makes the first account, only while there is none',
        'POST api/site-inquiries/aquatechservice' => 'own token (RequireServiceToken)',
        'POST api/site-inquiries/aquatechshop' => 'own token (RequireShopToken)',
        'POST api/team/set-password' => 'token of the mail',
        'PUT api/site-figures/aquatechservice' => 'own token (RequireServiceToken)',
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

    public function test_only_the_routes_on_the_list_work_without_a_sign_in(): void
    {
        $public = [];
        foreach (self::routes() as $route) {
            $middleware = $route->gatherMiddleware();
            // api/shop/... exists only in the tests (tests/Support/shop-api-routes.php).
            if (! str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), 'api/shop/') || in_array('auth:sanctum', $middleware, true) || in_array('auth:web', $middleware, true)) {
                continue;
            }
            $public[] = implode('|', array_diff($route->methods(), ['HEAD'])).' '.$route->uri();
        }
        sort($public);

        $this->assertSame(array_keys(self::PUBLIC), $public, 'API routes without a sign-in');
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
