<?php

namespace App\Domains\Webshop\Storefront\Forms;

use Illuminate\Http\Request;

/**
 * The shop's cart cookie (Melding: TAK-0176), the same format and limits as the storefront (hub/backend/src/webshop/
 * storefront-cart.js): base64url of a JSON list of [code, qty]; at most 60 lines, 9999 per line and 3600 characters.
 * The cookie is only a wish list: prices, VAT and stock are worked out again on every page.
 */
final class ShopCart
{
    public const COOKIE = 'aquatech_winkelwagen';

    public const MAX_LINES = 60;

    public const MAX_QTY = 9999;

    private const MAX_COOKIE_CHARS = 3600;

    private const CODE_MAX = 81;

    private const MAX_AGE = 30 * 24 * 60 * 60;

    /**
     * The lines in the cookie; invalid or too large content gives an empty cart.
     *
     * @return list<array{code: string, qty: int}>
     */
    public static function read(Request $request): array
    {
        $raw = ShopVisitor::cookie($request, self::COOKIE);
        if ($raw === null || $raw === '' || strlen($raw) > self::MAX_COOKIE_CHARS) {
            return [];
        }
        $json = base64_decode(strtr($raw, '-_', '+/'), true);
        $list = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($list) || ! array_is_list($list)) {
            return [];
        }
        $lines = [];
        $seen = [];
        foreach (array_slice($list, 0, self::MAX_LINES) as $entry) {
            if (! is_array($entry) || ! array_is_list($entry)) {
                continue;
            }
            $code = mb_substr(mb_strtoupper(trim(is_scalar($entry[0] ?? null) ? (string) $entry[0] : '')), 0, self::CODE_MAX);
            $qty = is_numeric($entry[1] ?? null) ? (int) floor((float) $entry[1]) : 0;
            if ($code !== '' && $qty >= 1 && ! isset($seen[$code])) {
                $seen[$code] = true;
                $lines[] = ['code' => $code, 'qty' => min(self::MAX_QTY, $qty)];
            }
        }

        return $lines;
    }

    /**
     * Adds lines: an existing line gets the quantity added, a new one goes last. What does not fit (too many lines, too many
     * pieces or a too large cookie) is skipped.
     *
     * @param  list<array{code: string, qty: int}>  $current
     * @param  list<array{code: string, qty: int}>  $additions  Codes already upper-case.
     * @return array{lines: list<array{code: string, qty: int}>, skipped: list<string>}
     */
    public static function add(array $current, array $additions): array
    {
        $next = $current;
        $skipped = [];
        foreach ($additions as $addition) {
            $index = null;
            foreach ($next as $position => $line) {
                if ($line['code'] === $addition['code']) {
                    $index = $position;
                    break;
                }
            }
            if ($index !== null) {
                $raised = $next;
                $raised[$index] = ['code' => $next[$index]['code'], 'qty' => $next[$index]['qty'] + $addition['qty']];
                if ($raised[$index]['qty'] > self::MAX_QTY || strlen(self::encode($raised)) > self::MAX_COOKIE_CHARS) {
                    $skipped[] = $addition['code'];
                } else {
                    $next = $raised;
                }

                continue;
            }
            $candidate = [...$next, ['code' => $addition['code'], 'qty' => min(self::MAX_QTY, $addition['qty'])]];
            if (count($candidate) > self::MAX_LINES || strlen(self::encode($candidate)) > self::MAX_COOKIE_CHARS) {
                $skipped[] = $addition['code'];

                continue;
            }
            $next = $candidate;
        }

        return ['lines' => $next, 'skipped' => $skipped];
    }

    /**
     * The Set-Cookie value that stores these lines (an empty cart clears the cookie).
     *
     * @param  list<array{code: string, qty: int}>  $lines
     */
    public static function header(Request $request, array $lines): string
    {
        $kept = array_slice($lines, 0, self::MAX_LINES);
        while ($kept !== [] && strlen(self::encode($kept)) > self::MAX_COOKIE_CHARS) {
            array_pop($kept);
        }
        $value = self::encode($kept);
        $parts = [self::COOKIE.'='.$value, 'Path=/', 'Max-Age='.($value !== '' ? self::MAX_AGE : 0), 'HttpOnly', 'SameSite=Lax'];
        if (ShopVisitor::secure($request)) {
            $parts[] = 'Secure';
        }

        return implode('; ', $parts);
    }

    /**
     * The cookie text of the lines, as JSON.stringify writes it.
     *
     * @param  list<array{code: string, qty: int}>  $lines
     */
    public static function encode(array $lines): string
    {
        if ($lines === []) {
            return '';
        }
        $json = (string) json_encode(array_map(static fn (array $line): array => [$line['code'], $line['qty']], $lines), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }
}
