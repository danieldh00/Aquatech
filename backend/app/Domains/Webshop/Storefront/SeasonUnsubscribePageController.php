<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\ServiceRequests\Season\SeasonUnsubscribe;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops the seizoensherinneringen with the signed link from the mail (Melding: TAK-0531), at /account/seizoensherinneringen/.
 * Opening the link changes nothing (mail scanners open links too): the page shows a button, and only that POST stops the mails.
 * No login needed, and never a name or address on the page: the link can be passed on.
 */
final class SeasonUnsubscribePageController
{
    /** Attempts per visitor per hour. */
    public const int MAX_ATTEMPTS = 20;

    public function __construct(private readonly SeasonUnsubscribe $unsubscribe) {}

    public function show(Request $request): Response
    {
        $slash = ProfilePageController::withSlash($request);
        if ($slash !== null) {
            return $slash;
        }
        $link = self::linkOf($request);
        $valid = $link !== null && $this->unsubscribe->account($link['id'], $link['sig']) !== null;

        return $this->page($request, $valid ? 'confirm' : 'invalid', $valid ? $link : null);
    }

    public function stop(Request $request): Response
    {
        if (ProfilePageController::crossSite($request)) {
            return response('Verzoek van een andere site geweigerd.', 403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if (AccountLimit::exceeded('shop-season-unsubscribe:'.hash('sha256', 'ip:'.$request->ip()), self::MAX_ATTEMPTS, 3600)) {
            return $this->page($request, 'limit', null, 429);
        }
        $link = self::linkOf($request);
        $user = $link === null ? null : $this->unsubscribe->account($link['id'], $link['sig']);
        if (! $user instanceof User) {
            return $this->page($request, 'invalid', null, 422);
        }
        $this->unsubscribe->stop($user);

        return $this->page($request, 'done', null);
    }

    /**
     * @param  array{id: string, sig: string}|null  $link
     */
    private function page(Request $request, string $state, ?array $link, int $status = 200): Response
    {
        $fields = $link === null ? [] : [['name' => 'id', 'value' => $link['id']], ['name' => 'sig', 'value' => $link['sig']]];
        $response = ProfilePageController::draw($request, '../../', 'Afmelden voor seizoensherinneringen', 'Stop de seizoensherinneringen van', ['kind' => 'season-unsubscribe', 'state' => $state, 'link' => $fields], $status);
        // The link fields stay out of the Referer of every link and resource on the page.
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * The fields of the link (query on the page, form fields on the POST), or null when one is missing.
     *
     * @return array{id: string, sig: string}|null
     */
    private static function linkOf(Request $request): ?array
    {
        $source = $request->isMethod('POST') ? $request->request : $request->query;
        // all(): a field sent as a list must not throw.
        $id = $source->all()['id'] ?? null;
        $sig = $source->all()['sig'] ?? null;

        return is_string($id) && is_string($sig) && preg_match('/^[0-9a-f]{64}$/', $sig) === 1 ? ['id' => $id, 'sig' => $sig] : null;
    }
}
