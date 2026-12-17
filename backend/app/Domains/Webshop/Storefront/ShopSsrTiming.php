<?php

namespace App\Domains\Webshop\Storefront;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Times the old shop page and the new (Vue + SSR) page of the same address on this server, so the speed of the new
 * path can be compared with the old one live (ADR 0154, Melding: TAK-0161; used by the monitoring check
 * `shop-ssr-snelheid` in Beheer > Systeem > Bewaking). The old time is the storefront's HTML answer; the new time is
 * view model plus Inertia SSR render, exactly what a visitor of the new page waits for (without nginx and network).
 */
final class ShopSsrTiming
{
    /** How many timed requests per page and path; the first (cold) request is not counted. */
    private const int RUNS = 5;

    /** The search term that always finds something in a shop with articles. */
    private const string SEARCH = 'a';

    /** @var array<string, array{label: string, switch: string, component: string}> Per page kind: name, switch and Vue page. */
    private const array KINDS = [
        'home' => ['label' => 'Startpagina', 'switch' => 'shopVueHome', 'component' => 'Shop/HomePage'],
        'product' => ['label' => 'Productpagina', 'switch' => 'shopVueProduct', 'component' => 'Shop/ProductPage'],
        'categorie' => ['label' => 'Categoriepagina', 'switch' => 'shopVueBrowse', 'component' => 'Shop/BrowsePage'],
        'groep' => ['label' => 'Hoofdcategoriepagina', 'switch' => 'shopVueBrowse', 'component' => 'Shop/BrowsePage'],
        'zoeken' => ['label' => 'Zoekpagina', 'switch' => 'shopVueSearch', 'component' => 'Shop/SearchPage'],
        'over-ons' => ['label' => 'Over ons', 'switch' => 'shopVueCms', 'component' => 'Shop/CmsPage'],
        'kennisbank' => ['label' => 'Kennisbank', 'switch' => 'shopVueCms', 'component' => 'Shop/CmsPage'],
        'advies' => ['label' => 'Advies', 'switch' => 'shopVueCms', 'component' => 'Shop/CmsPage'],
        'inloggen' => ['label' => 'Inlogpagina', 'switch' => 'shopVueAccount', 'component' => 'Shop/AccountPage'],
    ];

    /** Total time the check may take; the monitoring round must not wait for a slow storefront. */
    private const BUDGET_SECONDS = 20;

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopSwitch $switch) {}

    /**
     * Measures every page kind once per path: the median of several requests for the old and the new page.
     *
     * @return list<array{label: string, path: string, switchOn: bool, oldMs: float, newMs: float}>|null The timings, or null when the storefront cannot be reached.
     */
    public function measure(): ?array
    {
        $paths = $this->samplePaths();
        if ($paths === null) {
            return null;
        }
        $timings = [];
        $deadline = hrtime(true) + self::BUDGET_SECONDS * 1_000_000_000;
        foreach ($paths as $kind => $path) {
            if (hrtime(true) > $deadline) {
                break;
            }
            $definition = self::KINDS[$kind];
            $old = $this->median(fn (): bool => $this->oldPage($path));
            $new = $this->median(fn (): bool => $this->newPage($path, $definition['component']));
            if ($old === null || $new === null) {
                continue;
            }
            $timings[] = ['label' => $definition['label'], 'path' => $path, 'switchOn' => $this->switch->on($definition['switch']), 'oldMs' => $old, 'newMs' => $new];
        }

        return $timings;
    }

    /**
     * The address of one page per kind, found through the search view model (a product, its category, its main category).
     *
     * @return array<string, string>|null The path per kind of self::KINDS (kinds without a sample are left out); null when the storefront is unreachable.
     */
    private function samplePaths(): ?array
    {
        try {
            $answer = Http::withHeaders($this->headers(true))->timeout(10)->get($this->base().'/__shop-vm/zoeken/?q='.self::SEARCH);
        } catch (ConnectionException) {
            return null;
        }
        $model = $answer->json();
        if ($answer->status() !== 200 || ! is_array($model)) {
            return null;
        }
        $paths = ['home' => '', 'zoeken' => 'zoeken/?q='.self::SEARCH, 'over-ons' => 'over-ons/', 'kennisbank' => 'kennisbank/', 'advies' => 'advies/', 'inloggen' => 'inloggen/'];
        $card = is_array($model['cards'] ?? null) && is_array($model['cards'][0] ?? null) ? $model['cards'][0] : [];
        $layout = is_array($model['layout'] ?? null) ? $model['layout'] : [];
        $group = is_array($layout['groups'] ?? null) && is_array($layout['groups'][0] ?? null) ? $layout['groups'][0] : [];
        if (is_string($card['slug'] ?? null) && $card['slug'] !== '' && ! isset($card['subItems'])) {
            $paths = ['product' => 'product/'.rawurlencode($card['slug']).'/'] + $paths;
        }
        if (is_string($card['categorySlug'] ?? null) && $card['categorySlug'] !== '') {
            $paths['categorie'] = 'categorie/'.rawurlencode($card['categorySlug']).'/';
        }
        if (is_string($group['slug'] ?? null) && $group['slug'] !== '') {
            $paths['groep'] = 'groep/'.rawurlencode($group['slug']).'/';
        }

        return $paths;
    }

    /**
     * The median time in milliseconds of repeated requests (one cold request first).
     *
     * @param  callable(): bool  $request  Performs one request, true when the page answered.
     * @return float|null The median, or null when the page does not answer normally.
     */
    private function median(callable $request): ?float
    {
        $times = [];
        for ($run = 0; $run <= self::RUNS; $run++) {
            $started = hrtime(true);
            if (! $request()) {
                return null;
            }
            if ($run > 0) {
                $times[] = (hrtime(true) - $started) / 1e6;
            }
        }
        sort($times);

        return round($times[intdiv(count($times), 2)], 1);
    }

    /** Fetches the old storefront page (the way a visitor's request reaches it). */
    private function oldPage(string $path): bool
    {
        try {
            return Http::withHeaders($this->headers(false))->withOptions(['allow_redirects' => false])->timeout(10)->get($this->base().'/'.$path)->status() === 200;
        } catch (ConnectionException) {
            return false;
        }
    }

    /** Draws the new page (view model plus SSR). */
    private function newPage(string $path, string $component): bool
    {
        $request = Request::create('/'.$path, 'GET');

        return $this->renderer->render($request, (string) parse_url($path, PHP_URL_PATH), $component, '', true)?->getStatusCode() === 200;
    }

    /**
     * The headers of a request of this check: a visitor from this server, not counted as a real visit (X-Shop-Test).
     *
     * @param  bool  $model  Whether the request is for a view model (internal address).
     * @return array<string, string>
     */
    private function headers(bool $model): array
    {
        $headers = ['X-Shop-Test' => '1', 'X-Forwarded-Proto' => 'https', 'Cf-Connecting-Ip' => '127.0.0.1'];

        return $model ? $headers + ['X-Shop-View-Model' => '1', 'Accept' => 'application/json'] : $headers;
    }

    private function base(): string
    {
        return rtrim(config()->string('services.storefront.url'), '/');
    }
}
