<?php

namespace App\Domains\Adres;

/**
 * Reads and normalises the parts of a Dutch address: postcode, house number and addition, also out of free text.
 */
final class AddressText
{
    /** A postcode in free text: four digits and two letters, with or without a space. */
    private const string POSTCODE_IN_TEXT = '/(?<![0-9A-Za-z])([1-9]\d{3})\s?([A-Za-z]{2})(?![0-9A-Za-z])/';

    /** "1234ab" becomes "1234AB"; empty when it is no valid postcode (no SA, SD, SS). */
    public static function postcode(string $value): string
    {
        $compact = strtoupper((string) preg_replace('/\s+/', '', $value));

        return preg_match('/^[1-9]\d{3}(?!SA|SD|SS)[A-Z]{2}$/', $compact) === 1 ? $compact : '';
    }

    /** House number as digits (1 to 99999); empty when it is not one. */
    public static function houseNumber(string $value): string
    {
        $text = trim($value);

        return preg_match('/^\d{1,5}$/', $text) === 1 && (int) $text > 0 ? (string) (int) $text : '';
    }

    /** Addition in capitals without spaces or dashes ("a" becomes "A", "2" stays), at most 6 characters. */
    public static function suffix(string $value): string
    {
        $clean = strtoupper((string) preg_replace('/[\s-]+/', '', $value));

        return (string) preg_replace('/[^A-Z0-9]/', '', substr($clean, 0, 6));
    }

    /** "1234AB" as "1234 AB". */
    public static function spacedPostcode(string $postcode): string
    {
        return substr($postcode, 0, 4).' '.substr($postcode, 4);
    }

    /** A comparable form: lower case, without spaces, commas and dashes. */
    public static function comparable(string $text): string
    {
        return (string) preg_replace('/[\s,\-]+/u', '', mb_strtolower($text));
    }

    /**
     * The possible readings of an address text as postcode, house number and addition. The part before the postcode
     * ends in house number and addition ("Tuinstraat 12A"). An addition made of digits is ambiguous ("12" + "2" =
     * "122"), so every split is returned. Digits in a street name ("Plein 1940-1945") are not a house number.
     *
     * @return list<array{postcode: string, house_number: string, suffix: string}>
     */
    public static function candidates(string $text): array
    {
        $flat = trim((string) preg_replace('/\s+/', ' ', $text));
        if (preg_match(self::POSTCODE_IN_TEXT, $flat, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }
        $postcode = self::postcode($match[1][0].$match[2][0]);
        if ($postcode === '') {
            return [];
        }

        $street = rtrim(substr($flat, 0, $match[0][1]), " ,\t");
        $parts = explode(' ', $street);
        $last = $parts[count($parts) - 1];
        $previous = count($parts) > 1 ? $parts[count($parts) - 2] : '';
        $readings = preg_match('/^\d/', $last) === 1 ? [$last] : [];
        if (preg_match('/^\d/', $previous) === 1 && $last !== '') {
            $readings[] = $previous.$last;
        }

        $candidates = [];
        foreach ($readings as $reading) {
            $compact = str_replace('-', '', $reading);
            if (preg_match('/^\d+/', $compact, $digits) !== 1) {
                continue;
            }
            $digitCount = strlen(substr($digits[0], 0, 5));
            for ($length = $digitCount; $length >= 1; $length--) {
                $number = self::houseNumber(substr($compact, 0, $length));
                if ($number !== '') {
                    $candidates[] = ['postcode' => $postcode, 'house_number' => $number, 'suffix' => self::suffix(substr($compact, $length, 6))];
                }
            }
        }

        return array_slice($candidates, 0, 10);
    }
}
