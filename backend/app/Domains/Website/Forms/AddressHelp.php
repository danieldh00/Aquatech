<?php

namespace App\Domains\Website\Forms;

use App\Domains\Adres\AddressLookup;
use App\Domains\Adres\AddressText;
use App\Domains\Adres\AddressUnavailable;

/** The address of a postcode and house number for the contact form, or why there is none. Only a help: the form can always be sent without. */
final readonly class AddressHelp
{
    public function __construct(private AddressLookup $lookup) {}

    /** @return array{address: ?string, message: ?string} */
    public function find(string $postcode, string $number, string $suffix): array
    {
        $postcode = AddressText::postcode($postcode);
        // Many people type the addition with the number: "12a" or "12-2".
        if ($postcode === '' || preg_match('/^\s*0*([1-9]\d{0,4})(?!\d)(.*)$/s', $number, $parts) !== 1) {
            return $this->nothing('Vul een geldige postcode (1234 AB) en een huisnummer in.');
        }
        $number = $parts[1];
        $suffix = $this->suffix($parts[2].$suffix);
        try {
            $addresses = $this->lookup->docs($postcode, $number);
        } catch (AddressUnavailable) {
            return $this->nothing('Het adres kan nu niet worden opgezocht. U kunt het formulier gewoon versturen.');
        }
        $addresses = array_filter($addresses, static fn (array $one): bool => $one['straatnaam'] !== '' && $one['woonplaatsnaam'] !== '');
        if ($addresses === []) {
            return $this->nothing('Geen adres gevonden. Controleer de postcode en het huisnummer, of vul het adres zelf in.');
        }
        foreach ($addresses as $one) {
            if ($this->suffix($one['huisletter'].$one['huisnummertoevoeging']) === $suffix) {
                return ['address' => "{$one['straatnaam']} {$number}{$suffix}, ".AddressText::spacedPostcode($postcode)." {$one['woonplaatsnaam']}", 'message' => null];
            }
        }

        return $this->nothing($suffix === ''
            ? 'Bij dit huisnummer hoort een toevoeging, bijvoorbeeld A.'
            : 'Deze toevoeging is niet bekend bij dit huisnummer. Controleer de toevoeging, of vul het adres zelf in.');
    }

    /** @return array{address: null, message: string} */
    private function nothing(string $message): array
    {
        return ['address' => null, 'message' => $message];
    }

    /** Letter and addition together, in capitals, without spaces and dashes. */
    private function suffix(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }
}
