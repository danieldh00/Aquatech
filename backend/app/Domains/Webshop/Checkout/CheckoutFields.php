<?php

namespace App\Domains\Webshop\Checkout;

use App\Domains\Klanten\VatNumber;

/**
 * The fields of the checkout form (Melding: TAK-0181): cleaned, checked in the same order with the same messages as
 * the old storefront (web-orders.js sanitizeCheckout, addressProblem, deliverySameOf, dropshippingOf; api-web-orders.js
 * splitStreet; mailer.js validEmail), so the visitor gets the same answer to the same input.
 *
 * @phpstan-type Fields array<string, string>
 * @phpstan-type Checked array{name: string, company: string, email: string, phone: string, street: string, postcode: string, city: string, delivery_same: bool, note: string, vat_number: string, delivery_street: string, delivery_postcode: string, delivery_city: string}
 * @phpstan-type Problem array{error: string, field: string}
 */
final class CheckoutFields
{
    /**
     * Text as the shop keeps it: control characters become a space, trimmed, at most $max characters.
     */
    public static function clean(string $value, int $max): string
    {
        return mb_substr(self::trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $value)), 0, $max);
    }

    /**
     * Whether the delivery address equals the billing address. The form sends deliveryForm=1, so an unticked box can be
     * told from an older request without the field; only then a missing deliverySame=ja means "different".
     *
     * @param  Fields  $fields
     */
    public static function deliverySame(array $fields): bool
    {
        return ! (($fields['deliveryForm'] ?? '') === '1' && ($fields['deliverySame'] ?? '') !== 'ja');
    }

    /**
     * Checks the details the visitor filled in.
     *
     * @param  Fields  $fields  The form.
     * @param  string  $method  The shipping method (pickup needs no address).
     * @param  string  $country  The delivery country.
     * @param  string  $billingCountry  The country of the billing address.
     * @param  bool  $business  A business account: company name required, a VAT number is checked.
     * @return array{value: Checked}|Problem
     */
    public static function sanitize(array $fields, string $method, string $country, string $billingCountry, bool $business): array
    {
        $note = (string) preg_replace('/[\x00-\x09\x0b-\x1f\x7f]+/u', ' ', str_replace("\r", '', $fields['note'] ?? ''));
        $value = [
            'name' => self::clean($fields['name'] ?? '', 80),
            'company' => self::clean($fields['company'] ?? '', 80),
            'email' => mb_strtolower(self::clean($fields['email'] ?? '', 200)),
            'phone' => self::clean($fields['phone'] ?? '', 30),
            'street' => self::clean($fields['street'] ?? '', 120),
            'postcode' => mb_strtoupper(self::clean($fields['postcode'] ?? '', 10)),
            'city' => self::clean($fields['city'] ?? '', 60),
            'delivery_same' => self::deliverySame($fields),
            'note' => mb_substr(self::trim($note), 0, 500),
            'vat_number' => $business ? VatNumber::normalize($fields['vatNumber'] ?? '') : '',
            'delivery_street' => '',
            'delivery_postcode' => '',
            'delivery_city' => '',
        ];
        if (mb_strlen($value['name']) < 2) {
            return ['error' => 'Vul je naam in.', 'field' => 'name'];
        }
        if (! self::validEmail($value['email'])) {
            return ['error' => 'Vul een geldig e-mailadres in.', 'field' => 'email'];
        }
        if ($business) {
            if (mb_strlen($value['company']) < 2) {
                return ['error' => 'Vul de bedrijfsnaam in.', 'field' => 'company'];
            }
            if ($value['vat_number'] !== '' && ! VatNumber::isValid($value['vat_number'])) {
                return ['error' => 'Vul een geldig btw-nummer in, bijvoorbeeld NL123456789B01, of laat het leeg.', 'field' => 'vatNumber'];
            }
        }
        if ($method === 'ophalen') {
            return ['value' => $value];
        }
        $billing = self::addressProblem($value['street'], $value['postcode'], $value['city'], $value['delivery_same'] ? $country : $billingCountry, false);
        if (isset($billing['error'])) {
            return $billing;
        }
        $value['postcode'] = $billing['postcode'];
        if (! $value['delivery_same']) {
            $value['delivery_street'] = self::clean($fields['deliveryStreet'] ?? '', 120);
            $value['delivery_postcode'] = mb_strtoupper(self::clean($fields['deliveryPostcode'] ?? '', 10));
            $value['delivery_city'] = self::clean($fields['deliveryCity'] ?? '', 60);
            $delivery = self::addressProblem($value['delivery_street'], $value['delivery_postcode'], $value['delivery_city'], $country, true);
            if (isset($delivery['error'])) {
                return $delivery;
            }
            $value['delivery_postcode'] = $delivery['postcode'];
        }

        return ['value' => $value];
    }

    /**
     * Checks one address for completeness; a Dutch postcode is written as 1234 AB.
     *
     * @return Problem|array{postcode: string}
     */
    public static function addressProblem(string $street, string $postcode, string $city, string $country, bool $delivery): array
    {
        $field = static fn (string $name): string => $delivery ? 'delivery'.ucfirst($name) : $name;
        if (mb_strlen($street) < 3) {
            return ['error' => $delivery ? 'Vul de straat en het huisnummer van het afleveradres in.' : 'Vul je straat en huisnummer in.', 'field' => $field('street')];
        }
        if (! ShippingQuote::validPostcode($country, $postcode)) {
            $where = $delivery ? 'bij het afleveradres ' : '';

            return ['error' => $country === 'NL' ? "Vul {$where}een geldige postcode in, bijvoorbeeld 8071 AB." : "Vul {$where}een geldige postcode in.", 'field' => $field('postcode')];
        }
        if (mb_strlen($city) < 2) {
            return ['error' => $delivery ? 'Vul de woonplaats van het afleveradres in.' : 'Vul je woonplaats in.', 'field' => $field('city')];
        }

        return ['postcode' => $country === 'NL' ? (string) preg_replace('/^([0-9]{4})\s?([A-Z]{2})$/', '$1 $2', $postcode) : $postcode];
    }

    /**
     * The dropshipping choice: the order goes straight to the customer's own customer (with their own packing slip,
     * uploaded after ordering) and the proof of delivery to this address.
     *
     * @param  Fields  $fields
     * @return array{value: string|null}|Problem The proof address, null when not asked, or the problem.
     */
    public static function dropshipping(array $fields, string $method): array
    {
        if (($fields['dropshipping'] ?? '') !== 'ja') {
            return ['value' => null];
        }
        if ($method === 'ophalen') {
            return ['error' => 'Dropshipping kan alleen met bezorgen; kies een andere verzendmethode of schakel dropshipping uit.', 'field' => 'dropshipping'];
        }
        $proof = mb_strtolower(self::clean($fields['dropshipProofEmail'] ?? '', 200));
        if (! self::validEmail($proof)) {
            return ['error' => 'Vul het e-mailadres in waar het afleverbewijs naartoe moet.', 'field' => 'dropshipProofEmail'];
        }

        return ['value' => $proof];
    }

    /**
     * Splits a street line into street and house number (with addition): "Hoofdstraat 12 A" gives "Hoofdstraat" and
     * "12 A"; without a number at the end the whole line is the street.
     *
     * @return array{street: string, house_number: string}
     */
    public static function splitStreet(string $street): array
    {
        $text = trim($street);
        if (preg_match('/^(.*?\S)\s+(\d+\s*[A-Za-z0-9\-\/ ]{0,10})$/', $text, $match) === 1) {
            return ['street' => trim($match[1]), 'house_number' => trim((string) preg_replace('/\s+/', ' ', $match[2]))];
        }

        return ['street' => $text, 'house_number' => ''];
    }

    /**
     * Whether a value is a usable e-mail address (at most 200 characters; an international domain counts in its ASCII
     * form).
     */
    public static function validEmail(string $value): bool
    {
        if (mb_strlen($value) > 200) {
            return false;
        }
        $address = self::trim($value);
        $at = mb_strrpos($address, '@');
        if ($at === false || $at < 1 || preg_match('/^[^\s@<>()",;:]+$/u', mb_substr($address, 0, $at)) !== 1) {
            return false;
        }
        $domain = mb_substr($address, $at + 1);
        $ascii = $domain === '' ? false : idn_to_ascii($domain, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
        if ($ascii === false) {
            return false;
        }
        $labels = explode('.', strtolower($ascii));
        if (count($labels) < 2) {
            return false;
        }
        foreach ($labels as $label) {
            if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', $label) !== 1) {
                return false;
            }
        }

        return true;
    }

    /** Trims white space at both ends, Unicode spaces included (as JavaScript's trim). */
    private static function trim(string $value): string
    {
        return (string) preg_replace('/^[\s\x{a0}\x{feff}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}]+|[\s\x{a0}\x{feff}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}]+$/u', '', $value);
    }
}
