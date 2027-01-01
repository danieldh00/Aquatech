<?php

namespace App\Domains\Purchasing\Parcels;

/**
 * Reads the parcel number and the carrier from a track & trace link (Melding: TAK-0649). The link itself is never opened
 * by the server, so nobody can make it call an address. Pure functions.
 */
final class TrackingLink
{
    public const int MAX = 500;

    /** Names of query fields that hold the number, the surest first; compared in lower case without - and _. */
    private const array FIELDS = [
        'tc', 'trackingid', 'trackingnumber', 'tracknumbers', 'trackingnumbers', 'tracknum', 'trknbr', 'parcelnumber', 'parcelno', 'parcelid', 'piececode', 'idc', 'awb', 'nspediz', 'brtcode', 'consignment', 'cons',
        'shipmentid', 'shipmentnumber', 'numerospedizione', 'barcode', 'match', 'nums', 'numbers', 'number', 'tracking', 'track', 'parcel', 'query', 'search', 'code', 'id', 'q',
    ];

    /**
     * A safe link to keep and show: https, a normal host name, no sign-in details and no control characters. Else null.
     */
    public static function clean(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '' || strlen($raw) > self::MAX || preg_match('/[\s\x00-\x1f\x7f<>"\'\\\\`]/u', $raw) !== 0) {
            return null;
        }
        $parts = parse_url($raw);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }
        // A name with a dot and letters at the end: no IP address, no localhost, no name from inside the network.
        if (preg_match('/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+(?:[a-z]{2,24}|xn--[a-z0-9-]{2,59})$/', strtolower($parts['host'] ?? '')) !== 1
            || preg_match('/\.(?:local|localhost|internal|lan|home|test|invalid|example)$/', strtolower($parts['host'] ?? '')) === 1) {
            return null;
        }

        return $raw;
    }

    /**
     * The number and the carrier of a checked link; an empty text for what cannot be read. A number that is known already
     * helps to find the carrier.
     *
     * @return array{number: string, carrier: string}
     */
    public static function read(string $url, string $known = ''): array
    {
        $parts = parse_url($url);
        $parts = is_array($parts) ? $parts : [];
        $carrier = Carriers::ofHost(strtolower($parts['host'] ?? ''));
        if (str_starts_with(strtolower($parts['path'] ?? ''), '/lnk/')) {
            // A short link from a mail of DHL: the page behind it shows the number only after the postcode.
            return ['number' => $known, 'carrier' => self::narrow($carrier, $known)];
        }
        $number = $known ?: self::fromFields($parts['query'] ?? '') ?: (self::fromFields($parts['fragment'] ?? '') ?: self::fromPath(($parts['path'] ?? '').'/'.($parts['fragment'] ?? '')));

        return ['number' => $number, 'carrier' => self::narrow($carrier, $number)];
    }

    /** A parcel number in capitals without spaces and dots, or '' when it cannot be one. */
    public static function number(string $raw): string
    {
        $number = strtoupper((string) preg_replace('/[\s.]+/', '', trim($raw)));

        return ! self::mailCode($number) && preg_match('/^(?=(?:[^0-9]*[0-9]){4})[A-Z0-9-]{5,50}$/', $number) === 1 ? $number : '';
    }

    /** A code of a link in a mail of DHL (CID...): it opens a page, but no carrier knows it as a parcel. */
    public static function mailCode(string $number): bool
    {
        return preg_match('/^\s*CID/i', $number) === 1;
    }

    private static function fromFields(string $query): string
    {
        $values = [];
        // A page in the browser has its fields behind the #: #/results?id=123.
        $start = strrpos($query, '?');
        foreach (explode('&', $start === false ? $query : substr($query, $start + 1)) as $pair) {
            [$name, $value] = [...explode('=', $pair, 2), ''];
            $name = str_replace(['-', '_'], '', strtolower(urldecode($name)));
            $values[$name] ??= urldecode($value);
        }
        foreach (self::FIELDS as $field) {
            // Several numbers in one link are several parcels: the first would be a guess.
            $number = isset($values[$field]) && preg_match('/[,;|]/', $values[$field]) !== 1 ? self::number($values[$field]) : '';
            if ($number !== '') {
                return $number;
            }
        }

        return '';
    }

    /** The last part of the address that looks like a parcel number: long enough and mostly digits. */
    private static function fromPath(string $path): string
    {
        foreach (array_reverse(explode('/', $path)) as $part) {
            // PostNL puts country and postcode behind the number: 3SABCD1234567-NL-1234AB.
            $part = (string) preg_replace('/-[A-Z]{2}-[A-Z0-9 ]+$/i', '', rawurldecode($part));
            if (preg_match('/^(?=(?:[^0-9]*[0-9]){6})[A-Za-z0-9]{8,40}$/', $part) === 1) {
                return self::number($part);
            }
        }

        return '';
    }

    /** DHL has one website for several networks; the form of the number tells which one. */
    private static function narrow(string $carrier, string $number): string
    {
        if ($carrier === '') {
            return Carriers::ofNumber($number);
        }
        if ($carrier !== 'dhl') {
            return $carrier;
        }

        $known = preg_match('/^\d{10}$/', $number) === 1 ? 'dhl-express' : (str_starts_with($number, '3S') ? 'dhl-nl' : Carriers::ofNumber($number));

        return str_starts_with($known, 'dhl') ? $known : 'dhl';
    }
}
