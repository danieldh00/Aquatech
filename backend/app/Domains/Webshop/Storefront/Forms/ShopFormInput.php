<?php

namespace App\Domains\Webshop\Storefront\Forms;

use Illuminate\Http\Request;

/**
 * Small readers of a shop form handled by Laravel (Melding: TAK-0181), the same as the old storefront and its API client
 * (hub/backend/src/webshop/form-fill.js fillMsOf, shop-api.js visitorOf, beveiliging/auth.js clientKey), so limits and
 * spam checks count the same visitor the API counted when the storefront called it.
 */
final class ShopFormInput
{
    /** A form older than this (ms) has no usable fill time. */
    private const MAX_FILL_MS = 24 * 60 * 60 * 1000;

    /**
     * A form field as text, as String(value ?? '') in the storefront: an array or missing field is empty.
     *
     * @param  Request  $request  The form.
     * @param  string  $name  The field.
     * @param  int|null  $max  Cut to this many characters.
     */
    public static function text(Request $request, string $name, ?int $max = null): string
    {
        $value = $request->input($name);
        $text = is_scalar($value) ? (string) $value : '';

        return $max === null ? $text : mb_substr($text, 0, $max);
    }

    /**
     * The milliseconds between making and sending the form (hidden field `opened`); 0 when missing, in the future or older than a day.
     */
    public static function fillMs(Request $request): int
    {
        $raw = self::text($request, 'opened');
        $opened = preg_match('/^\d{1,15}$/', $raw) === 1 ? (int) $raw : 0;
        $elapsed = (int) floor(microtime(true) * 1000) - $opened;

        return $opened > 0 && $elapsed >= 0 && $elapsed <= self::MAX_FILL_MS ? $elapsed : 0;
    }

    /**
     * The fields SpamGuard reads, as the storefront relayed them to the API: an empty honeypot (a filled one is handled
     * before) and the fill time.
     */
    public static function spamInput(Request $request): Request
    {
        $relayed = Request::create('/', 'POST', ['website' => '', 'form_ms' => (string) self::fillMs($request)]);
        $relayed->server->set('REMOTE_ADDR', (string) $request->ip());

        return $relayed;
    }

    /**
     * The visitor as the API counted it (ThrottleShopVisitors::visitorOf of the storefront's X-Shop-Visitor header): a hash
     * of the address (IPv4, or the IPv6 /64 network).
     */
    public static function visitor(Request $request): string
    {
        $fingerprint = substr(hash('sha256', 'aquatech-shop-bezoeker:'.self::clientKey((string) $request->ip())), 0, 32);

        return hash('sha256', $fingerprint);
    }

    /**
     * The address a limit counts: IPv4 as it is (also an IPv4-mapped IPv6 address), IPv6 as its /64 network.
     */
    public static function clientKey(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return $ip;
        }
        $packed = inet_pton($ip);
        if ($packed === false) {
            return $ip;
        }
        /** @var array<int, int> $groups */
        $groups = array_values((array) unpack('n8', $packed));
        if (array_slice($groups, 0, 5) === [0, 0, 0, 0, 0] && $groups[5] === 0xFFFF) {
            return implode('.', [$groups[6] >> 8, $groups[6] & 255, $groups[7] >> 8, $groups[7] & 255]);
        }

        return implode(':', array_map(static fn (int $group): string => dechex($group), array_slice($groups, 0, 4))).'::/64';
    }

    /**
     * The form fields in the order they were sent, read from the raw body: PHP's own parsing would turn the dots and
     * spaces of article codes in field names (q:UD.KBI.20.12) into underscores. A field sent twice becomes a list, as
     * Node's querystring does. At most $max fields (Express' parameterLimit is 1000).
     *
     * @return array<string, string|list<string>>
     */
    public static function rawFields(Request $request, int $max = 1000): array
    {
        if (! str_starts_with(strtolower((string) $request->headers->get('Content-Type', '')), 'application/x-www-form-urlencoded')) {
            return [];
        }
        $fields = [];
        foreach (array_slice(explode('&', $request->getContent()), 0, $max) as $pair) {
            if ($pair === '') {
                continue;
            }
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $name = urldecode($name);
            $value = urldecode($value);
            if (! array_key_exists($name, $fields)) {
                $fields[$name] = $value;
            } else {
                $fields[$name] = [...(array) $fields[$name], $value];
            }
        }

        return $fields;
    }
}
