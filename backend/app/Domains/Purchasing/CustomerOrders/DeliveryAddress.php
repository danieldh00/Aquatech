<?php

namespace App\Domains\Purchasing\CustomerOrders;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchasingText;
use Illuminate\Validation\ValidationException;

/**
 * The delivery address of a purchase order for a customer order (Melding: TAK-0022, ADR 0128): the customer of the
 * order, one of our own locations (`DeliveryLocations`, Melding: TAK-0651) or another address. Kept as text on the order, so the PDF and the
 * mail show exactly what was chosen. A concept follows the customer order (`CustomerOrderSupply::followAddress`), a sent order does not.
 *
 * @phpstan-type Address array{name: string, street: string, postcode: string, city: string, country: string, contact?: string}
 */
final class DeliveryAddress
{
    /** What a supplier needs to deliver somewhere (Melding: TAK-0661). */
    private const array NEEDED = ['name', 'street', 'postcode', 'city'];

    /**
     * Checks an address typed by a user (kind `klant` or `anders`); the warehouse always comes from the profile.
     *
     * @param  array<string, mixed>  $raw
     * @param  bool  $complete  also the name and the postcode are needed, as for a customer order
     * @return Address
     */
    public static function clean(array $raw, bool $complete = false): array
    {
        $address = self::normal($raw);
        if (preg_match('/^[A-Z]{2}$/', $address['country']) !== 1) {
            throw ValidationException::withMessages(['delivery.country' => [PurchasingText::get('customer_order.delivery_country')]]);
        }
        $errors = [];
        foreach (self::missing($address, $complete) as $field) {
            $errors['delivery.'.$field] = [PurchasingText::get('customer_order.delivery_missing', ['field' => self::labels([$field])])];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $address;
    }

    /**
     * The fields that are still empty.
     *
     * @param  array<string, mixed>|null  $address
     * @return list<string>
     */
    public static function missing(?array $address, bool $complete = true): array
    {
        return array_values(array_filter($complete ? self::NEEDED : ['street', 'city'], static fn (string $field): bool => ! is_string($address[$field] ?? null) || trim($address[$field]) === ''));
    }

    /**
     * Fields as words for a message: "postcode en plaats".
     *
     * @param  list<string>  $fields
     */
    public static function labels(array $fields): string
    {
        $labels = array_map(static fn (string $field): string => PurchasingText::get('customer_order.delivery_fields.'.$field), $fields);
        $last = (string) array_pop($labels);

        return $labels === [] ? $last : implode(', ', $labels).' en '.$last;
    }

    /**
     * Whether two addresses are the same text, apart from spaces and the capitals of the postcode.
     *
     * @param  array<string, mixed>|null  $left
     * @param  array<string, mixed>|null  $right
     */
    public static function same(?array $left, ?array $right): bool
    {
        return $left !== null && $right !== null && self::normal($left) === self::normal($right);
    }

    /**
     * An address in the form it is kept: single spaces, a postcode in capitals, and NL without a country.
     *
     * @param  array<string, mixed>  $raw
     * @return Address
     */
    public static function normal(array $raw): array
    {
        $text = static fn (string $key, int $max): string => mb_substr(trim((string) preg_replace('/\s+/', ' ', is_scalar($raw[$key] ?? null) ? (string) $raw[$key] : '')), 0, $max);
        $address = [
            'name' => $text('name', 120),
            'street' => $text('street', 120),
            'postcode' => mb_strtoupper($text('postcode', 12)),
            'city' => $text('city', 80),
            'country' => mb_strtoupper($text('country', 2)),
        ];
        if ($address['country'] === '') {
            $address['country'] = 'NL';
        }

        return $address;
    }

    /**
     * Our warehouse: the company name and the address of the profile (street on the first line, "1234 AB Plaats" on
     * the last).
     *
     * @param  array{name: string, address: string}  $profile
     * @return Address
     */
    public static function warehouse(array $profile): array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/\r?\n|,/', $profile['address']) ?: []), static fn (string $part): bool => $part !== ''));
        $last = $parts === [] ? '' : $parts[count($parts) - 1];
        $place = preg_match('/^(\d{4}\s?[A-Za-z]{2})\s+(.+)$/', $last, $match) === 1;

        return [
            'name' => mb_substr($profile['name'], 0, 120),
            'street' => mb_substr($parts[0] ?? '', 0, 120),
            'postcode' => $place ? mb_strtoupper($match[1]) : '',
            'city' => mb_substr($place ? $match[2] : (count($parts) > 1 ? $last : ''), 0, 80),
            'country' => 'NL',
        ];
    }

    /**
     * The address as lines for the PDF and the mail; the country only when it is not the Netherlands, then the contact person of an own location.
     *
     * @param  Address|null  $address
     * @return list<string>
     */
    public static function lines(?array $address): array
    {
        if ($address === null) {
            return [];
        }

        return array_values(array_filter([
            $address['name'],
            $address['street'],
            trim($address['postcode'].' '.$address['city']),
            $address['country'] !== 'NL' ? $address['country'] : '',
            $address['contact'] ?? '',
        ], static fn (string $line): bool => $line !== ''));
    }

    /** Whether the kind is one of the three. */
    public static function validKind(string $kind): bool
    {
        return in_array($kind, PurchaseOrder::DELIVERY_KINDS, true);
    }
}
