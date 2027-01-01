<?php

namespace App\Domains\Klanten;

/**
 * Splits the address text of a customer card or quote (lines: street and number, postcode and city, optionally the
 * country) into the fields an order needs. Used by the orders of Webshop and the conversion of a quote.
 *
 * @phpstan-type ParsedAddress array{name: string, company: string|null, street: string, house_number: string, postcode: string, city: string, country: string}
 */
final class AddressParser
{
    /**
     * @return ParsedAddress
     */
    public static function parse(string $text, string $name, ?string $company): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $text) ?: []), static fn (string $line): bool => $line !== ''));
        // Typed on one line: "Dorpsstraat 1, 8071 AA Nunspeet" (Melding: TAK-0661).
        if (count($lines) === 1 && preg_match('/^(.+?)[\s,]+(\d{4}\s?[A-Za-z]{2})[\s,]+(\D+)$/u', $lines[0], $match) === 1) {
            $lines = [rtrim($match[1], ', '), $match[2].' '.$match[3]];
        }
        $street = $lines[0] ?? '';
        $number = '';
        if (preg_match('/^(.*?\D)[\s,]+(\d+\s?[A-Za-z0-9\-\/]{0,6})$/u', $street, $match) === 1) {
            $street = trim($match[1]);
            $number = trim($match[2]);
        }
        $place = $lines[1] ?? '';
        $postcode = '';
        $city = $place;
        if (preg_match('/^(\d{4}\s?[A-Za-z]{2})\s+(.+)$/u', $place, $match) === 1) {
            $postcode = mb_strtoupper($match[1]);
            $city = trim($match[2]);
        }
        $country = $lines[2] ?? '';

        return [
            'name' => mb_substr($name, 0, 160),
            'company' => $company === null ? null : mb_substr($company, 0, 160),
            'street' => mb_substr($street, 0, 160),
            'house_number' => mb_substr($number, 0, 20),
            'postcode' => mb_substr($postcode, 0, 12),
            'city' => mb_substr($city, 0, 80),
            'country' => preg_match('/^[A-Za-z]{2}$/', $country) === 1 ? mb_strtoupper($country) : 'NL',
        ];
    }
}
