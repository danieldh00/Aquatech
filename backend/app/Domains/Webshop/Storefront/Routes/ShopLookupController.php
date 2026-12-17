<?php

namespace App\Domains\Webshop\Storefront\Routes;

use App\Domains\Adres\AddressLookup;
use App\Domains\Adres\AddressText;
use App\Domains\Adres\AddressUnavailable;
use App\Domains\Klanten\VatChecker;
use App\Domains\Klanten\VatNumber;
use App\Domains\Webshop\Storefront\Forms\ShopVisitor;
use App\Domains\Webshop\Storefront\Models\JsValue;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * The two look-ups of the shop's forms, moved from the old storefront to Laravel with the same answers (Melding:
 * TAK-0184): the address of a postcode and house number for the address fields (GET /adres/, registerAddressRoute and
 * createAddressLookup in hub/backend/src/platform/address-lookup.js) and the check of a VAT number at checkout
 * (GET /btw/, TAK-0024 in storefront.js with vies.js): only the outcome, the name and the address VIES knows; it writes
 * nothing and never changes the VAT.
 */
final class ShopLookupController
{
    /** Address look-ups per visitor per minute. */
    private const int ADDRESS_PER_MINUTE = 30;

    /** VAT checks per visitor per minute. */
    private const int VAT_PER_MINUTE = 10;

    /** How long a VIES answer is remembered (not an unreachable VIES: the next try asks again). */
    private const int VIES_CACHE_SECONDS = 6 * 60 * 60;

    /** How long the shop waits for VIES. */
    private const int VIES_TIMEOUT_SECONDS = 6;

    /**
     * The address of a postcode and house number (with an addition when given), or why there is none.
     *
     * @param  Request  $request  The visitor's request (postcode, huisnummer, toevoeging).
     * @return Response JSON.
     */
    public function address(Request $request, AddressLookup $lookup): Response
    {
        $refused = ShopGate::refused($request) ?? ShopGate::limited($request, 'adres', self::ADDRESS_PER_MINUTE);
        if ($refused !== null) {
            return $refused;
        }
        // JavaScript's \s and trim() also take the white space outside ASCII: clean that first, then the shared rules apply.
        $postcode = AddressText::postcode((string) preg_replace('/['.JsValue::SPACE.']+/u', '', mb_scrub(ShopGate::queryString($request, 'postcode'), 'UTF-8')));
        $number = AddressText::houseNumber(JsValue::trim(mb_scrub(ShopGate::queryString($request, 'huisnummer'), 'UTF-8')));
        $suffix = self::suffix(ShopGate::queryString($request, 'toevoeging'));
        if ($postcode === '' || $number === '') {
            return self::json(['error' => 'invalid', 'message' => 'Vul een geldige postcode (1234 AB) en een huisnummer in.'], 400);
        }
        try {
            $docs = $lookup->docs($postcode, $number);
        } catch (AddressUnavailable) {
            return self::json(['error' => 'unavailable', 'message' => 'Het adres kon nu niet worden opgezocht. Probeer het later opnieuw.'], 502);
        }

        return self::json(self::answerOf($docs, $postcode, $number, $suffix));
    }

    /**
     * The check of a VAT number for a signed-in shop account: valid, invalid or unreachable, with the name and the
     * first address reading VIES gives.
     *
     * @param  Request  $request  The visitor's request (nummer).
     * @return Response JSON.
     */
    public function vat(Request $request, ShopVisitor $visitor): Response
    {
        $refused = ShopGate::refused($request) ?? ShopGate::limited($request, 'vies-afrekenen', self::VAT_PER_MINUTE);
        if ($refused !== null) {
            return $refused;
        }
        if ($visitor->user($request) === null) {
            return self::json(['error' => 'login_required', 'message' => 'Log in om een btw-nummer te controleren.'], 401);
        }
        $number = mb_substr((string) preg_replace('/['.JsValue::SPACE.'.\-]/u', '', mb_strtoupper(mb_scrub(ShopGate::queryString($request, 'nummer'), 'UTF-8'))), 0, 40);
        if (! VatNumber::isValid($number)) {
            return self::json(['vatNumber' => $number, 'status' => 'ongeldig', 'name' => '', 'address' => null]);
        }
        $found = self::viesCheck($number);
        $known = $found['status'] === 'geldig';
        $candidate = $known ? (AddressText::candidates($found['address'])[0] ?? null) : null;

        return self::json([
            'vatNumber' => $number, 'status' => $found['status'], 'name' => $known && $found['name'] !== '---' ? $found['name'] : '',
            'address' => $candidate === null ? null : ['postcode' => $candidate['postcode'], 'houseNumber' => $candidate['house_number'], 'suffix' => $candidate['suffix']],
        ]);
    }

    /**
     * The answer for the address field (lookup and pickAddress in address-lookup.js): with an addition it must exist,
     * without one the plain address is taken; a number with only additions asks for the addition.
     *
     * @param  list<array<string, string>>  $docs  The BAG addresses of the postcode and number.
     * @return array<string, mixed>
     */
    public static function answerOf(array $docs, string $postcode, string $number, string $suffix): array
    {
        if ($docs === []) {
            return ['found' => false];
        }
        $picked = null;
        $suffixRequired = false;
        foreach ($docs as $doc) {
            if ($suffix !== '' ? self::suffixOf($doc) === $suffix : self::suffixOf($doc) === '') {
                $picked = $doc;
                break;
            }
        }
        if ($picked === null && $suffix !== '') {
            return ['found' => false, 'suffixUnknown' => true];
        }
        if ($picked === null) {
            [$picked, $suffixRequired] = [$docs[0], true];
        }
        if (($picked['straatnaam'] ?? '') === '' || ($picked['woonplaatsnaam'] ?? '') === '') {
            return ['found' => false];
        }
        if ($suffixRequired) {
            return ['found' => false, 'suffixRequired' => true];
        }

        return [
            'found' => true, 'street' => $picked['straatnaam'], 'houseNumber' => $number, 'suffix' => $suffix, 'suffixRequired' => false,
            'postcode' => AddressText::spacedPostcode($postcode), 'city' => $picked['woonplaatsnaam'],
        ];
    }

    /**
     * The addition of a BAG address: letter and addition together, capitals, no spaces or dashes (suffixOf).
     *
     * @param  array<string, string>  $doc
     */
    private static function suffixOf(array $doc): string
    {
        return strtoupper((string) preg_replace('/[\s-]+/', '', ($doc['huisletter'] ?? '').($doc['huisnummertoevoeging'] ?? '')));
    }

    /**
     * The addition as the storefront cleaned it (normalizeSuffix): capitals, no spaces or dashes, at most six characters
     * before the other signs go. JavaScript upper-cases every letter, so this uses the multibyte form.
     */
    private static function suffix(string $value): string
    {
        $clean = mb_strtoupper((string) preg_replace('/['.JsValue::SPACE.'-]+/u', '', mb_scrub($value, 'UTF-8')));

        return (string) preg_replace('/[^A-Z0-9]/u', '', mb_substr($clean, 0, 6));
    }

    /**
     * VIES's answer about a VAT number, as vies.js gave it to the shop: status, name (at most 120 characters) and the
     * address on up to five lines; remembered six hours, an unreachable VIES is not remembered.
     *
     * @return array{status: string, name: string, address: string}
     */
    public static function viesCheck(string $number): array
    {
        $key = 'shop-vies:'.$number;
        $cached = Cache::get($key);
        if (is_array($cached) && is_string($cached['status'] ?? null) && is_string($cached['name'] ?? null) && is_string($cached['address'] ?? null)) {
            return ['status' => $cached['status'], 'name' => $cached['name'], 'address' => $cached['address']];
        }
        $unreachable = ['status' => 'onbereikbaar', 'name' => '', 'address' => ''];
        try {
            $response = Http::acceptJson()->timeout(self::VIES_TIMEOUT_SECONDS)
                ->post(VatChecker::URL, ['countryCode' => substr($number, 0, 2), 'vatNumber' => substr($number, 2)]);
        } catch (ConnectionException) {
            return $unreachable;
        }
        $valid = $response->json('valid');
        if (! $response->successful() || ! is_bool($valid)) {
            return $unreachable;
        }
        $name = $response->json('name');
        $address = $response->json('address');
        $result = [
            'status' => $valid ? 'geldig' : 'ongeldig',
            'name' => mb_substr(JsValue::trim((string) preg_replace('/[\x{0000}-\x{001f}\x{007f}]/u', ' ', is_scalar($name) && $name !== false ? (string) $name : '')), 0, 120),
            'address' => self::cleanAddress(is_scalar($address) && $address !== false ? (string) $address : ''),
        ];
        Cache::put($key, $result, self::VIES_CACHE_SECONDS);

        return $result;
    }

    /**
     * The address VIES gives, on up to five clean lines, at most 250 characters; '---' (VIES may not show it) is empty
     * (cleanAddress in vies.js).
     */
    public static function cleanAddress(string $raw): string
    {
        $lines = [];
        foreach (explode("\n", str_replace("\r", '', mb_scrub($raw, 'UTF-8'))) as $line) {
            $line = JsValue::trim(JsValue::squash((string) preg_replace('/[\x{0000}-\x{001f}\x{007f}]/u', ' ', $line)));
            if ($line !== '') {
                $lines[] = $line;
            }
        }
        if (($lines[0] ?? null) === '---') {
            return '';
        }

        return mb_substr(implode("\n", array_slice($lines, 0, 5)), 0, 250);
    }

    /**
     * A JSON answer as Express's res.json gave it, never cached (registerAddressRoute and the VIES route set no-store).
     *
     * @param  array<string, mixed>  $body
     */
    private static function json(array $body, int $status = 200): Response
    {
        $json = (string) json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS);

        return ShopGate::withHeaders(response($json, $status, ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store']));
    }
}
