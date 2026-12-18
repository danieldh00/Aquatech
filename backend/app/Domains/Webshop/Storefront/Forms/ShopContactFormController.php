<?php

namespace App\Domains\Webshop\Storefront\Forms;

use App\Domains\Webshop\Http\Contact\ContactController;
use App\Domains\Webshop\Storefront\Models\JsValue;
use App\Domains\Webshop\Storefront\Models\NativeShopPages;
use App\Domains\Webshop\Storefront\ProfilePageController;
use App\Domains\Webshop\Storefront\Routes\ShopGate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The contact form of the shop (POST /contact/), handled by Laravel instead of the old storefront (Melding: TAK-0184).
 * Step for step as its handler in hub/backend/src/webshop/storefront.js with contact.js and api-contact.js (API mode):
 * the cross-site refusal before the body, the body limit, 5 messages an hour per visitor, the hidden field, the clean
 * up and its errors, the fill time, the captcha, then the contact API of this app (ContactController, SpamGuard). A
 * refused message draws the contact page again with its error and the filled-in values.
 */
final class ShopContactFormController
{
    /** The storefront's body limit of the contact form (express.urlencoded 12kb). */
    private const BODY_BYTES = 12288;

    /** The storefront's contact limiter: 5 messages an hour per visitor. */
    private const PER_HOUR = 5;

    /** Faster than this (milliseconds between opening and sending) no person fills the form in (MIN_FILL_MS in contact.js). */
    private const MIN_FILL_MS = 2500;

    /** The subjects the form offers (SUBJECTS in contact.js), by key. */
    private const SUBJECTS = ['bestelling', 'product', 'advies', 'retour', 'anders'];

    /** The ThrottleShopVisitors bucket of the contact API route the storefront called. */
    private const BUCKET = ['contact', 10, 1000];

    public function __construct(private readonly NativeShopPages $pages) {}

    /**
     * POST /contact/: sends the message to the company, then back to the contact page with ?verstuurd=1.
     */
    public function __invoke(Request $request): Response
    {
        $refused = ShopGate::refused($request);
        if ($refused !== null) {
            return $refused;
        }
        if (in_array($request->headers->get('sec-fetch-site'), ['cross-site', 'same-site'], true)) {
            return ShopFormPages::crossSite();
        }
        if (strlen($request->getContent()) > self::BODY_BYTES) {
            return response('Payload Too Large', 413, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store']);
        }
        $limited = ShopGate::limited($request, 'contact', self::PER_HOUR, 3600);
        if ($limited !== null) {
            return $limited;
        }
        $fields = ShopFormInput::rawFields($request);
        // The hidden field is filled in: a robot. Pretend it worked.
        if (self::field($fields, 'website') !== '') {
            return ProfilePageController::relative('./?verstuurd=1', 303);
        }
        $values = [
            'name' => self::clean(self::field($fields, 'name'), 120, false),
            'email' => mb_strtolower(self::clean(self::field($fields, 'email'), 254, false)),
            'phone' => self::clean(self::field($fields, 'phone'), 40, false),
            'orderNumber' => self::clean(self::field($fields, 'orderNumber'), 40, false),
            'subject' => is_string($fields['subject'] ?? null) && in_array($fields['subject'], self::SUBJECTS, true) ? $fields['subject'] : '',
            'message' => self::clean(self::field($fields, 'message'), 4000, true),
        ];
        $error = match (true) {
            $values['name'] === '' => 'Vul je naam in.',
            ! self::validEmail($values['email']) => 'Vul een geldig e-mailadres in.',
            $values['subject'] === '' => 'Kies een onderwerp.',
            mb_strlen($values['message']) < 10 => 'Schrijf je vraag in minstens 10 tekens.',
            default => '',
        };
        // Without a (valid) opening moment, or one in the future, it counts as too fast.
        $opened = preg_match('/^\d{1,15}$/', self::field($fields, 'opened')) === 1 ? (int) self::field($fields, 'opened') : 0;
        $now = (int) floor(microtime(true) * 1000);
        $formMs = $opened > 0 && $opened <= $now ? $now - $opened : 0;
        if ($formMs < self::MIN_FILL_MS) {
            return $this->page($request, 422, 'Het formulier is te snel verstuurd. Wacht een paar seconden en probeer het opnieuw.', $values);
        }
        $refusal = app(ShopCaptcha::class)->refusal($request, 'contact');
        if ($refusal !== null) {
            return $this->page($request, $refusal['status'], $refusal['message'], $values);
        }
        if ($error !== '') {
            return $this->page($request, 422, $error, $values);
        }
        $answer = ShopAccountApi::call($request, ContactController::class, [
            'name' => $values['name'], 'email' => $values['email'], 'phone' => $values['phone'] !== '' ? $values['phone'] : null,
            'order_number' => $values['orderNumber'] !== '' ? $values['orderNumber'] : null, 'subject' => $values['subject'],
            'message' => $values['message'], 'website' => '', 'form_ms' => $formMs,
        ], self::BUCKET);
        if ($answer['status'] === 202) {
            return ProfilePageController::relative('./?verstuurd=1', 303);
        }
        $message = is_string($answer['data']['message'] ?? null) ? $answer['data']['message'] : 'Je bericht kon niet worden verstuurd. Probeer het later opnieuw of bel ons.';

        return $this->page($request, in_array($answer['status'], [422, 429, 503], true) ? $answer['status'] : 502, $message, $values);
    }

    /**
     * The contact page again with the error and the filled-in values, in the status of the refusal.
     *
     * @param  array<string, string>  $values
     */
    private function page(Request $request, int $status, string $error, array $values): Response
    {
        $page = $request->duplicate();
        $page->setMethod('GET');
        $page->server->set('QUERY_STRING', '');
        $rootPrefix = str_starts_with($request->getPathInfo(), '/test/') ? '../' : '';
        $response = $this->pages->contact($page, $rootPrefix, ['error' => $error, 'values' => $values]);
        if ($response === null) {
            return response('Deze pagina is even niet beschikbaar. Probeer het over een paar minuten opnieuw.', 503, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex', 'Retry-After' => '60']);
        }
        $response->setStatusCode($status);

        return $response;
    }

    /**
     * A form field as String(value || '') in the storefront: a field sent twice is its values joined with commas.
     *
     * @param  array<string, string|list<string>>  $fields
     */
    private static function field(array $fields, string $name): string
    {
        $value = $fields[$name] ?? '';

        return is_array($value) ? implode(',', $value) : $value;
    }

    /**
     * A field as text without control characters, line breaks kept only where allowed (cleanText in contact.js).
     */
    private static function clean(string $value, int $max, bool $multiLine): string
    {
        $text = (string) preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}]/u', ' ', $value);
        $text = $multiLine ? (string) preg_replace('/\r\n?/', "\n", $text) : (string) preg_replace('/\s+/u', ' ', $text);

        return mb_substr(JsValue::trim($text), 0, $max);
    }

    /**
     * Whether a value is a usable e-mail address (validEmail in platform/mailer.js): at most 200 characters, a local part
     * without spaces or list characters, and a domain whose ASCII form has at least two labels of letters, digits and dashes.
     */
    private static function validEmail(string $value): bool
    {
        if (mb_strlen($value) > 200) {
            return false;
        }
        $address = JsValue::trim($value);
        $at = strrpos($address, '@');
        if ($at === false || $at < 1 || preg_match('/^[^\s@<>()",;:]+$/u', substr($address, 0, $at)) !== 1) {
            return false;
        }
        $domain = idn_to_ascii(substr($address, $at + 1), IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        $labels = explode('.', is_string($domain) ? $domain : '');

        return count($labels) >= 2 && array_all($labels, static fn (string $label): bool => preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label) === 1);
    }
}
