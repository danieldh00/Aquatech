<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\ShopProfile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Confirms a new e-mail address from Mijn profiel (Melding: TAK-0172) at /account/profiel/e-mail/, with the signed link
 * from the mail. Opening the link changes nothing (mail scanners open links too): the page shows a button, and only
 * that POST changes the address. No login needed: the link itself proves the request and the new mailbox.
 */
final class EmailChangePageController
{
    /** Attempts per visitor per hour (wrong or old links). */
    public const MAX_ATTEMPTS = 10;

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopProfile $profile) {}

    /**
     * Shows the button to confirm, or why the link no longer works.
     *
     * @param  Request  $request  The visitor's request with the link fields.
     * @return Response The page.
     */
    public function show(Request $request): Response
    {
        $slash = ProfilePageController::withSlash($request);
        if ($slash !== null) {
            return $slash;
        }
        $link = self::linkOf($request);
        $valid = $link !== null && $this->profile->linkUser($link['id'], $link['email'], (int) $link['exp'], $link['sig']) !== null;

        return $this->page($request, ['state' => $valid ? 'confirm' : 'invalid', 'email' => $valid ? $link['email'] : '', 'link' => $valid ? self::fields($link) : []]);
    }

    /**
     * Changes the address.
     *
     * @param  Request  $request  The visitor's request with the link fields.
     * @return Response The page with the outcome.
     */
    public function confirm(Request $request): Response
    {
        if (ProfilePageController::crossSite($request)) {
            return response('Verzoek van een andere site geweigerd.', 403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        if (AccountLimit::exceeded('shop-profile-email-link:'.hash('sha256', 'ip:'.$request->ip()), self::MAX_ATTEMPTS, 3600)) {
            return $this->page($request, ['state' => 'limit', 'email' => '', 'link' => []], 429);
        }
        $link = self::linkOf($request);
        $user = $link !== null ? $this->profile->linkUser($link['id'], $link['email'], (int) $link['exp'], $link['sig']) : null;
        if ($link === null || $user === null) {
            return $this->page($request, ['state' => 'invalid', 'email' => '', 'link' => []], 422);
        }
        if (! $this->profile->confirmEmailChange($user, $link['email'])) {
            return $this->page($request, ['state' => 'taken', 'email' => '', 'link' => []], 409);
        }

        return $this->page($request, ['state' => 'done', 'email' => $link['email'], 'link' => []]);
    }

    /**
     * @param  array{state: string, email: string, link: list<array{name: string, value: string}>}  $state
     */
    private function page(Request $request, array $state, int $status = 200): Response
    {
        $response = ProfilePageController::draw($this->renderer, $request, '../../../', 'Nieuw e-mailadres bevestigen', 'Bevestig je nieuwe e-mailadres bij', ['kind' => 'email-change', ...$state], $status);
        // The link fields stay out of the Referer of every link and resource on the page.
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    /**
     * The fields of the link (query on the page, form fields on the POST), or null when one is missing.
     *
     * @return array{id: string, email: string, exp: string, sig: string}|null
     */
    private static function linkOf(Request $request): ?array
    {
        $link = [];
        foreach (['id', 'email', 'exp', 'sig'] as $name) {
            $value = $request->isMethod('POST') ? $request->request->get($name) : $request->query->get($name);
            if (! is_string($value) || $value === '' || strlen($value) > 254) {
                return null;
            }
            $link[$name] = $value;
        }
        if (preg_match('/^\d{1,12}$/', $link['exp']) !== 1 || preg_match('/^[0-9a-f]{64}$/', $link['sig']) !== 1) {
            return null;
        }
        $link['email'] = mb_strtolower($link['email']);

        return $link;
    }

    /**
     * The link as hidden form fields for the button.
     *
     * @param  array{id: string, email: string, exp: string, sig: string}  $link
     * @return list<array{name: string, value: string}>
     */
    private static function fields(array $link): array
    {
        return array_map(fn (string $name): array => ['name' => $name, 'value' => $link[$name]], ['id', 'email', 'exp', 'sig']);
    }
}
