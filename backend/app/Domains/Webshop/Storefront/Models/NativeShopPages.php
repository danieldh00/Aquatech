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
     * @return Response|null The page; null when it could not be drawn.
     */
    public function contact(Request $request, string $rootPrefix): ?Response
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

        return $this->draw($request, $model, 'Shop/ContactPage', $rootPrefix, $flags, 'no-store', $started);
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
