<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\ShopPageRenderer;
use App\Domains\Webshop\Storefront\ShopSwitch;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shop pages whose view model this app builds itself instead of asking the old storefront (Melding: TAK-0183).
 *
 * The switch `shopPhpModels` (Beheer > Instellingen, default on) is only an emergency stop: off, every page fetches its
 * model from the old storefront again as before. A preview of unpublished content (?voorbeeld=1) also keeps the old
 * path, because only the old storefront knows the beheer session that may see the concept.
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Input from CmsPageModel
 */
final class NativeShopPages
{
    /** The switch setting. */
    public const string SWITCH = 'shopPhpModels';

    public function __construct(
        private readonly ShopPageRenderer $renderer,
        private readonly ShopSwitch $switch,
    ) {}

    /**
     * Whether this request gets a model built by this app.
     *
     * @param  Request  $request  The visitor's request.
     */
    public function handles(Request $request): bool
    {
        return $request->query('voorbeeld') !== '1' && $this->switch->on(self::SWITCH);
    }

    /**
     * The contact page /contact/ (contactHandler in storefront.js): the tiles from Beheer, the form, the outcome of a send.
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @param  array{error?: string, values?: array<string, string>}  $form  A refused send: its error and the filled-in values (empty = a plain visit).
     * @return Response|null The page; null when it could not be drawn.
     */
    public function contact(Request $request, string $rootPrefix, array $form = []): ?Response
    {
        $started = hrtime(true);
        $state = app(ShopPageState::class);
        $source = app(ShopModelSource::class);
        $flags = $state->flags($request);
        $model = ContactPageModel::of($source->content(), $flags, $source->groups(), [
            'plannerOn' => $state->plannerOn(),
            'version' => ShopModelSource::version(),
            'today' => ShopModelSource::today(),
            // The form posts to the contact API of this app (SpamGuard), which is always there.
            'formOn' => true,
            'sent' => $request->query('verstuurd') === '1',
            // The start of the fill time the form handler checks: never from a cache (Cache-Control no-store).
            'openedAt' => (int) floor(microtime(true) * 1000),
        ]);
        // A sent form that was refused (Melding: TAK-0184): its error and the values that may go back into the form.
        if ($form !== []) {
            $model['page'] = [...(is_array($model['page'] ?? null) ? $model['page'] : []), 'error' => $form['error'] ?? '', 'values' => (object) ($form['values'] ?? [])];
        }

        return $this->draw($request, $model, 'Shop/ContactPage', $rootPrefix, $flags, 'no-store', $started);
    }

    /**
     * The home page (homePage in storefront.js).
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $rootPrefix  Extra steps up for relative links: '../' on the test address, '' on the real one.
     * @return Response|null The page; null when it could not be drawn.
     */
    public function home(Request $request, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $model = HomePageModel::of($input);

        return $this->draw($request, $model, 'Shop/HomePage', $rootPrefix, $input['shop'], null, $started);
    }

    /**
     * A page from Beheer: /over-ons/, /pagina/<slug>/, /kennisbank/..., /advies/... (the CMS routes in storefront.js).
     *
     * @param  Request  $request  The visitor's request.
     * @param  string  $path  The page path below the shop root with trailing slash, percent-encoding kept.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @return Response|null The page; null for a page this app does not draw (a missing page, a default legal page),
     *                       which the caller then asks the old storefront for.
     */
    public function cms(Request $request, string $path, string $rootPrefix): ?Response
    {
        $started = hrtime(true);
        $input = $this->input($request);
        $query = $request->query('q');
        $model = self::cmsModel($path, is_string($query) ? $query : '', $input);
        if ($model === null) {
            return null;
        }

        return $this->draw($request, $model, 'Shop/CmsPage', $rootPrefix, $input['shop'], null, $started);
    }

    /**
     * The model of a page from Beheer by its path, as the CMS routes of the old storefront choose it.
     *
     * @param  string  $path  The page path with trailing slash, percent-encoding kept.
     * @param  string  $query  The search text (?q=) of the knowledge base.
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>|null The model; null for a page that does not exist (or a default legal page).
     */
    public static function cmsModel(string $path, string $query, array $input): ?array
    {
        // The old router did not take an empty step or a broken percent-encoding: those stay with it.
        if (str_contains($path, '//') || preg_match('/%(?![0-9a-fA-F]{2})/', $path) === 1) {
            return null;
        }
        $segments = array_map('rawurldecode', explode('/', trim($path, '/')));
        $pages = $input['content']['pages'];
        $today = $input['today'];
        $count = count($segments);
        $first = $segments[0];
        if ($first === 'over-ons' && $count === 1) {
            $own = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === 'over-ons');

            return $own !== null ? CmsPageModel::content($own, $input) : CmsPageModel::about($input);
        }
        if ($first === 'kennisbank' && $count === 1) {
            return CmsPageModel::knowledgeIndex('', $query, $input);
        }
        if ($first === 'kennisbank' && $count === 2) {
            return isset(ShopLayout::RUBRIEK_TITLES[$segments[1]]) ? CmsPageModel::knowledgeIndex($segments[1], $query, $input) : null;
        }
        if ($first === 'kennisbank' && $count === 3) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[2] && ShopKnowledge::typeOf($page) === 'artikel' && ($page['rubriek'] ?? null) === $segments[1] && ShopKnowledge::isShown($page, $today));

            return $page !== null ? CmsPageModel::article($page, $input) : null;
        }
        if ($first === 'advies' && $count === 1) {
            return CmsPageModel::adviceIndex($input);
        }
        if ($first === 'advies' && $count === 2) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[1] && ShopKnowledge::typeOf($page) === 'landing' && ShopKnowledge::isShown($page, $today));

            return $page !== null ? CmsPageModel::landing($page, $input) : null;
        }
        if ($first === 'pagina' && $count === 2) {
            $page = self::firstPage($pages, static fn (array $page): bool => ($page['slug'] ?? null) === $segments[1] && ShopKnowledge::typeOf($page) === 'informatie');

            return $page !== null ? CmsPageModel::content($page, $input) : null;
        }

        return null;
    }

    /**
     * The first page that passes a test.
     *
     * @param  list<array<string, mixed>>  $pages  The published pages.
     * @param  callable(array<string, mixed>): bool  $test  The test.
     * @return array<string, mixed>|null
     */
    private static function firstPage(array $pages, callable $test): ?array
    {
        foreach ($pages as $page) {
            if ($test($page)) {
                return $page;
            }
        }

        return null;
    }

    /**
     * What every page model reads: content, visitor flags, catalogue, planner link, version and today.
     *
     * @param  Request  $request  The visitor's request.
     * @return Input
     */
    private function input(Request $request): array
    {
        $state = app(ShopPageState::class);
        $source = app(ShopModelSource::class);
        $catalogue = $source->catalogue();

        /** @var list<array<string, mixed>> $groups */
        $groups = $catalogue['groups'];

        return [
            'content' => $source->content(),
            'shop' => $state->flags($request),
            'groups' => $groups,
            'catalogue' => $catalogue,
            'plannerOn' => $state->plannerOn(),
            'version' => ShopModelSource::version(),
            'today' => ShopModelSource::today(),
        ];
    }

    /**
     * Draws a model and puts the shop page headers on it.
     *
     * @param  Request  $request  The visitor's request.
     * @param  array<string, mixed>  $model  The view model.
     * @param  string  $component  The Vue page.
     * @param  string  $rootPrefix  Extra steps up for relative links.
     * @param  Flags  $flags  The shop flags of this visitor (ShopPageState::flags).
     * @param  string|null  $cacheControl  The page's own Cache-Control, null for the default.
     * @param  int  $started  hrtime(true) when building the model began.
     * @return Response|null The page; null when the SSR server could not draw it.
     */
    private function draw(Request $request, array $model, string $component, string $rootPrefix, array $flags, ?string $cacheControl, int $started): ?Response
    {
        $response = $this->renderer->draw($request, $model, $component, $rootPrefix, 200, (hrtime(true) - $started) / 1e6);
        if ($response === null) {
            return null;
        }
        ShopPageState::headers($response, $request, $flags, $cacheControl);
        app(ShopCaptcha::class)->allowScript($response);

        return $response;
    }
}
