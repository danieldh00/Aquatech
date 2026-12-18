<?php

namespace App\Domains\Purchasing\Shipments\Transport\Go;

/**
 * Reads a written address ("Dorpsstraat 1a\n8071 AA Nunspeet\nNederland") into fields, as a first fill of the GO!
 * form (Melding: TAK-0035). The user checks and corrects the result; nothing is sent without it.
 *
 * @phpstan-import-type GoAddress from GoSettings
 */
final class AddressText
{
    /** Country names that are written out, to their code. */
    private const array COUNTRIES = ['nederland' => 'NL', 'netherlands' => 'NL', 'belgie' => 'BE', 'belgië' => 'BE', 'belgium' => 'BE', 'duitsland' => 'DE', 'deutschland' => 'DE', 'germany' => 'DE'];

    /**
     * @return GoAddress
     */
    public static function parse(string $text, string $name = '', string $phone = '', string $email = ''): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R|,/u', $text) ?: []), static fn (string $line): bool => $line !== ''));
        $address = ['name' => mb_substr($name, 0, 40), 'street' => '', 'house_number' => '', 'postcode' => '', 'city' => '', 'country' => 'NL', 'phone' => mb_substr($phone, 0, 30), 'email' => mb_substr($email, 0, 80)];
        $rest = [];
        foreach ($lines as $line) {
            $lower = mb_strtolower($line);
            if (isset(self::COUNTRIES[$lower])) {
                $address['country'] = self::COUNTRIES[$lower];
            } elseif ($address['postcode'] === '' && preg_match('/^(\d{4}\s?[A-Za-z]{2}|\d{4,5})\s+(.+)$/u', $line, $match) === 1) {
                $address['postcode'] = mb_strtoupper(str_replace(' ', '', $match[1]));
                $address['city'] = mb_substr($match[2], 0, 40);
                if (preg_match('/^\d{5}$/', $address['postcode']) === 1) {
                    $address['country'] = 'DE';
                } elseif (preg_match('/^\d{4}$/', $address['postcode']) === 1) {
                    $address['country'] = 'BE';
                }
            } elseif ($address['street'] === '' && preg_match('/^(.+?)\s+(\d+\s*[A-Za-z]?(?:[-\/ ]?\w{1,4})?)$/u', $line, $match) === 1) {
                $address['street'] = mb_substr($match[1], 0, 60);
                $address['house_number'] = mb_substr(str_replace(' ', '', $match[2]), 0, 10);
            } else {
                $rest[] = $line;
            }
        }
        if ($address['name'] === '' && $rest !== []) {
            $address['name'] = mb_substr($rest[0], 0, 40);
        }

        return $address;
    }
}
