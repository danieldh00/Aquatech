<?php

namespace App\Domains\Purchasing\CustomerOrders;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchasingText;
use Illuminate\Validation\ValidationException;

/**
 * The delivery address of a purchase order for a customer order (Melding: TAK-0022, ADR 0128): the customer of the
 * order, one of our own locations (`DeliveryLocations`, Melding: TAK-0651) or another address. Kept as text on the order, so the PDF and the
 * mail show exactly what was chosen, also when the customer order changes later.
 *
 * @phpstan-type Address array{name: string, street: string, postcode: string, city: string, country: string, contact?: string}
 */
final class DeliveryAddress
{
    /**
     * Checks an address typed by a user (kind `klant` or `anders`); the warehouse always comes from the profile.
     *
     * @param  array<string, mixed>  $raw
     * @return Address
     */
    public static function clean(array $raw): array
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
        if (preg_match('/^[A-Z]{2}$/', $address['country']) !== 1) {
            throw ValidationException::withMessages(['delivery.country' => [PurchasingText::get('customer_order.delivery_country')]]);
        }
        if ($address['street'] === '' || $address['city'] === '') {
            throw ValidationException::withMessages(['delivery.street' => [PurchasingText::get('customer_order.delivery_address')]]);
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
