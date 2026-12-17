<?php

namespace App\Domains\Webshop\Storefront;

use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\ShopProfile;
use App\Domains\Webshop\Storefront\Forms\ShopCaptcha;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Mijn profiel" of a webshop customer at /account/profiel/ (Melding: TAK-0172), built only in the new stack: the old
 * storefront has no such page (customers had the app profile, which they no longer reach, TAK-0170). Three forms that
 * post to the same address: name and phone, a new e-mail address (current password, confirmed by a link to the new
 * address) and a new password (current password, every other shop session ends). The page borrows header and footer
 * from the view model of a storefront page without side effects (e-mail-bevestigen/, without the query) and is drawn
 * with the Vue shop page (SSR, no hydration): plain HTML forms, noindex, no-store.
 *
 * The shop routes run without session and CSRF middleware; a form is refused when the browser says it comes from
 * another site (Sec-Fetch-Site, Origin), and the session cookie is SameSite=Lax, as in the old storefront.
 */
final class ProfilePageController
{
    /** The storefront page whose view model gives the layout (no login needed, no side effects without query). */
    public const VIEW_MODEL_PATH = 'e-mail-bevestigen/';

    /** Saves per account per hour, every form together. */
    public const MAX_SAVES = 30;

    /** Wrong current passwords per account per quarter of an hour. */
    public const MAX_PASSWORD_FAILURES = 5;

    /** Confirmation links for a new address per account per hour. */
    public const MAX_EMAIL_MAILS = 5;

    /** Notices after a save (query `melding`), word for word on the page. */
    private const NOTICES = [
        'gegevens' => 'Je gegevens zijn opgeslagen.',
        'wachtwoord' => 'Je wachtwoord is gewijzigd. Je bent op je andere apparaten uitgelogd.',
        'e-mail-verstuurd' => 'We hebben een bevestigingslink naar je nieuwe e-mailadres gestuurd. Tot je bevestigt, blijft je huidige e-mailadres in gebruik.',
        'e-mail-gewijzigd' => 'Je e-mailadres is gewijzigd.',
    ];

    public function __construct(private readonly ShopPageRenderer $renderer, private readonly ShopProfile $profile) {}

    /**
     * Shows the profile.
     *
     * @param  Request  $request  The visitor's request.
     * @return Response The page, or a redirect to log in (or for staff to the profile in the app).
     */
    public function show(Request $request): Response
    {
        $slash = self::withSlash($request);
        if ($slash !== null) {
            return $slash;
        }
        $user = $this->profile->userOf($request);
        if ($user === null || ! $this->profile->isCustomer($user)) {
            return self::away($user);
        }
        $notice = $request->query('melding');

        return $this->page($request, $user, ['notice' => is_string($notice) && isset(self::NOTICES[$notice]) ? self::NOTICES[$notice] : '']);
    }

    /**
     * Handles one of the three forms (field `actie`: gegevens, e-mail or wachtwoord).
     *
     * @param  Request  $request  The visitor's request.
     * @return Response A redirect after a save (303), or the page with the error.
     */
    public function submit(Request $request): Response
    {
        if (self::crossSite($request)) {
            return response('Verzoek van een andere site geweigerd.', 403, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        $user = $this->profile->userOf($request);
        if ($user === null || ! $this->profile->isCustomer($user)) {
            return self::away($user, 303);
        }
        $action = $request->input('actie');
        if (! in_array($action, ['gegevens', 'e-mail', 'wachtwoord'], true)) {
            return $this->page($request, $user, ['form' => 'gegevens', 'error' => 'Dit formulier kennen we niet. Probeer het opnieuw.'], 422);
        }
        if (AccountLimit::exceeded('shop-profile:'.$user->id, self::MAX_SAVES, 3600)) {
            return $this->page($request, $user, ['form' => $action, 'error' => 'Je hebt je profiel te vaak gewijzigd. Probeer het over een uur opnieuw.'], 429);
        }

        return match ($action) {
            'gegevens' => $this->saveDetails($request, $user),
            'e-mail' => $this->changeEmail($request, $user),
            default => $this->changePassword($request, $user),
        };
    }

    /**
     * Name and phone.
     */
    private function saveDetails(Request $request, User $user): Response
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', self::text($request, 'naam')));
        $phone = trim((string) preg_replace('/\s+/u', ' ', self::text($request, 'telefoon')));
        $validator = Validator::make(['naam' => $name, 'telefoon' => $phone], [
            'naam' => ['required', 'string', 'max:160'],
            'telefoon' => ['nullable', 'string', 'regex:/^\+?[0-9 ()\.\/-]{6,25}$/'],
        ], ['telefoon.regex' => 'Vul een geldig telefoonnummer in (alleen cijfers, spaties en + ( ) - . /).'], ['naam' => 'naam', 'telefoon' => 'telefoonnummer']);
        if ($validator->fails()) {
            return $this->page($request, $user, ['form' => 'gegevens', 'error' => (string) $validator->errors()->first(), 'values' => ['naam' => $name, 'telefoon' => $phone]], 422);
        }
        $this->profile->saveDetails($user, $name, $phone === '' ? null : $phone);

        return self::relative('./?melding=gegevens', 303);
    }

    /**
     * A new e-mail address: current password, unique, then a confirmation link to the new address.
     */
    private function changeEmail(Request $request, User $user): Response
    {
        $email = mb_strtolower(trim(self::text($request, 'email')));
        $fail = fn (string $error, int $status = 422): Response => $this->page($request, $user, ['form' => 'e-mail', 'error' => $error, 'values' => ['email' => $email]], $status);
        $validator = Validator::make(['email' => $email], ['email' => ['required', 'string', 'email:rfc', 'max:254']], [], ['email' => 'nieuw e-mailadres']);
        if ($validator->fails()) {
            return $fail((string) $validator->errors()->first());
        }
        if ($email === mb_strtolower($user->email)) {
            return $fail('Dit is al je huidige e-mailadres.');
        }
        $passwordError = $this->passwordError($user, self::text($request, 'huidig_wachtwoord'));
        if ($passwordError !== null) {
            return $fail(...$passwordError);
        }
        if ($this->profile->emailTaken($user, $email)) {
            return $fail('Er is al een account met dit e-mailadres.');
        }
        if (AccountLimit::exceeded('shop-profile-email:'.$user->id, self::MAX_EMAIL_MAILS, 3600)) {
            return $fail('Je hebt te vaak een bevestigingslink gevraagd. Probeer het over een uur opnieuw.', 429);
        }

        return self::relative('./?melding='.($this->profile->requestEmailChange($user, $email) ? 'e-mail-verstuurd' : 'e-mail-gewijzigd'), 303);
    }

    /**
     * A new password: current password, the password rules of ADR 0013, twice the same, not the current one.
     */
    private function changePassword(Request $request, User $user): Response
    {
        $fail = fn (string $error, int $status = 422): Response => $this->page($request, $user, ['form' => 'wachtwoord', 'error' => $error], $status);
        $current = self::text($request, 'huidig_wachtwoord');
        $password = self::text($request, 'wachtwoord');
        $validator = Validator::make(
            ['wachtwoord' => $password, 'wachtwoord_confirmation' => self::text($request, 'wachtwoord2')],
            ['wachtwoord' => ['required', 'string', Password::min(12)->max(72)->uncompromised(), 'confirmed']],
            [],
            ['wachtwoord' => 'nieuw wachtwoord'],
        );
        $passwordError = $this->passwordError($user, $current);
        if ($passwordError !== null) {
            return $fail(...$passwordError);
        }
        if ($validator->fails()) {
            return $fail((string) $validator->errors()->first());
        }
        if (hash_equals($current, $password)) {
            return $fail('Kies een ander wachtwoord dan je huidige.');
        }
        $this->profile->changePassword($user, $password, $request);

        return self::relative('./?melding=wachtwoord', 303);
    }

    /**
     * Checks the current password, with a limit on wrong attempts per account.
     *
     * @return array{0: string, 1: int}|null The error and status, or null when the password is right.
     */
    private function passwordError(User $user, string $password): ?array
    {
        $key = 'shop-profile-password:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, self::MAX_PASSWORD_FAILURES)) {
            return ['Te vaak een verkeerd wachtwoord. Probeer het over een kwartier opnieuw.', 429];
        }
        if ($password === '') {
            return ['Vul je huidige wachtwoord in.', 422];
        }
        if (! $this->profile->checkPassword($user, $password)) {
            RateLimiter::hit($key, 15 * 60);

            return ['Je huidige wachtwoord klopt niet.', 422];
        }
        RateLimiter::clear($key);

        return null;
    }

    /**
     * Draws the profile page.
     *
     * @param  array{notice?: string, form?: string, error?: string, values?: array<string, string>}  $state  Notice, form with error and its values.
     */
    private function page(Request $request, User $user, array $state, int $status = 200): Response
    {
        $values = $state['values'] ?? [];
        $content = [
            'kind' => 'profile',
            'notice' => $state['notice'] ?? '',
            'form' => $state['form'] ?? '',
            'error' => $state['error'] ?? '',
            'name' => $values['naam'] ?? $user->name,
            'phone' => $values['telefoon'] ?? (string) $user->phone,
            'email' => $user->email,
            'newEmail' => $values['email'] ?? '',
            'emailVerified' => $user->email_verified_at !== null,
        ];

        return self::draw($this->renderer, $request, '../../', 'Mijn profiel', 'Je profiel bij', $content, $status);
    }

    /**
     * Draws a page of the profile with the layout of the storefront.
     *
     * @param  string  $root  Relative path to the shop root.
     * @param  string  $title  First part of the page title.
     * @param  string  $description  Start of the description; the shop name follows.
     * @param  array<string, mixed>  $content  The page part of the view model.
     * @param  bool  $exactDescription  Use the description as it is, without the shop name after it.
     * @param  ShopCaptcha|null  $captcha  For a page whose form Laravel checks with a captcha (Melding: TAK-0181): its site key
     *                                     and Content-Security-Policy come from this captcha instead of the storefront's.
     * @param  string  $script  An extra page script from the shop assets (e.g. account-link.js), as the storefront's model names it.
     */
    public static function draw(ShopPageRenderer $renderer, Request $request, string $root, string $title, string $description, array $content, int $status = 200, bool $exactDescription = false, ?ShopCaptcha $captcha = null, string $script = ''): Response
    {
        $transform = static function (array $model) use ($root, $title, $description, $content, $exactDescription, $captcha, $script): array {
            if ($captcha !== null) {
                $model = $captcha->withKey($model);
            }
            $head = is_array($model['head'] ?? null) ? $model['head'] : [];
            $current = is_string($head['title'] ?? null) ? $head['title'] : '';
            $shopName = str_contains($current, ' – ') ? substr($current, strrpos($current, ' – ') + strlen(' – ')) : 'de webshop';

            return array_merge($model, [
                'head' => array_merge($head, ['title' => $title.' – '.$shopName, 'description' => $exactDescription ? $description : $description.' '.$shopName.'.', 'noindex' => true, 'seo' => null]),
                'canonical' => false,
                'root' => $root,
                'scripts' => ['page' => $script],
                'page' => $content,
            ]);
        };
        // The layout is always read with GET: the storefront has no form behind this address, and a form's body (passwords)
        // must never go to it. Cookies and headers stay, so the header shows the same visitor.
        $layout = $request->duplicate();
        $layout->setMethod('GET');
        // The frame is built here (Melding: TAK-0183) unless the emergency switch sends it back to the old storefront.
        $native = app(NativeShopPages::class);
        $response = $native->handles($layout) ? $native->frame($layout, $transform) : null;
        $response ??= $renderer->render($layout, self::VIEW_MODEL_PATH, 'Shop/AccountPage', '', false, $transform);
        if ($response === null || $response->getStatusCode() !== 200) {
            return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
        }
        $response->setStatusCode($status);
        $captcha?->allowScript($response);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');
        // The forms post to this page: with `same-origin` the browser sends the Origin header that crossSite() checks.
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }

    /**
     * Whether the browser says the form comes from another site (as the old storefront checks it), or the Origin is
     * another host.
     */
    public static function crossSite(Request $request): bool
    {
        if (in_array($request->headers->get('sec-fetch-site'), ['cross-site', 'same-site'], true)) {
            return true;
        }
        $origin = $request->headers->get('origin');

        return is_string($origin) && $origin !== 'null' && parse_url($origin, PHP_URL_HOST) !== $request->getHost();
    }

    /**
     * Where a visitor goes who may not see the profile: to log in, or (staff) to the profile in the app.
     */
    private static function away(?User $user, int $status = 302): Response
    {
        return self::relative($user === null ? '../../inloggen/' : '../../app/profiel/', $status);
    }

    /**
     * The address with trailing slash, as the old storefront redirects (relative links on the page need it).
     *
     * @return Response|null The redirect, or null when the address already ends with a slash.
     */
    public static function withSlash(Request $request): ?Response
    {
        $path = (string) parse_url($request->getRequestUri(), PHP_URL_PATH);
        if (str_ends_with($path, '/')) {
            return null;
        }
        $query = ShopPageRenderer::rawQuery($request);

        return self::relative(basename($path).'/'.($query !== null ? '?'.$query : ''), 302);
    }

    /**
     * A redirect to a relative address, as the old storefront answers (relative, so it also works under /test/ and behind a proxy).
     */
    public static function relative(string $location, int $status): Response
    {
        return response('', $status, ['Location' => $location, 'Cache-Control' => 'no-store']);
    }

    /** A text field of the form ('' when missing or not a text), at most 1024 characters. */
    private static function text(Request $request, string $name): string
    {
        $value = $request->input($name);

        return is_string($value) ? mb_substr($value, 0, 1024) : '';
    }
}
