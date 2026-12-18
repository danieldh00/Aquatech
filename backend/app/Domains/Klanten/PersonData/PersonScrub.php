<?php

namespace App\Domains\Klanten\PersonData;

use App\Domains\Klanten\Customer;

/**
 * The stand-in values the person-data sources write when they erase a person, shared so every domain erases the same
 * way: the name becomes "Verwijderde persoon", contact data becomes empty, and fields that are not personal (country,
 * VAT rate, amounts) stay so reports and totals keep adding up.
 */
final class PersonScrub
{
    /** Stand-in for a required e-mail column: never a real mailbox (.invalid is reserved). */
    public const string EMAIL = 'verwijderd@verwijderd.invalid';

    /** The personal keys of a customer snapshot as quotes, work orders and invoices store it. */
    private const array CUSTOMER_KEYS = ['contact', 'email', 'phone', 'address', 'vat_number', 'company', 'kvk_number'];

    /** The personal keys of a postal address as web orders store it. */
    private const array ADDRESS_KEYS = ['company', 'street', 'house_number', 'addition', 'postcode', 'city'];

    /** The personal keys of the acceptance proof of a quote. */
    private const array ACCEPTANCE_KEYS = ['ip', 'user_agent', 'signature', 'reason', 'order_address', 'order_note'];

    /**
     * A customer snapshot (`customer` column) without name and contact data; other keys stay.
     *
     * @param  array<array-key, mixed>|null  $customer
     * @return array<array-key, mixed>
     */
    public static function customer(?array $customer): array
    {
        $customer ??= [];
        foreach (self::CUSTOMER_KEYS as $key) {
            if (array_key_exists($key, $customer)) {
                $customer[$key] = '';
            }
        }
        $customer['name'] = CustomerRecordSource::ANONYMOUS_NAME;

        return $customer;
    }

    /**
     * A postal address without the person and the street; the country stays (VAT and shipping reports use it).
     *
     * @param  array<array-key, mixed>|null  $address
     * @return array<array-key, mixed>
     */
    public static function address(?array $address): array
    {
        $address ??= [];
        foreach (self::ADDRESS_KEYS as $key) {
            if (array_key_exists($key, $address)) {
                $address[$key] = '';
            }
        }
        $address['name'] = CustomerRecordSource::ANONYMOUS_NAME;

        return $address;
    }

    /**
     * The acceptance proof of a quote without who signed it and from where; the answer, the moment and the amounts
     * stay as proof that the quote was accepted.
     *
     * @param  array<array-key, mixed>|null  $acceptance
     * @return array<array-key, mixed>|null
     */
    public static function acceptance(?array $acceptance): ?array
    {
        if ($acceptance === null) {
            return null;
        }
        foreach (self::ACCEPTANCE_KEYS as $key) {
            if (array_key_exists($key, $acceptance)) {
                $acceptance[$key] = null;
            }
        }
        if (array_key_exists('name', $acceptance)) {
            $acceptance['name'] = CustomerRecordSource::ANONYMOUS_NAME;
        }

        return $acceptance;
    }

    /**
     * The e-mail addresses of the person (customer record and sign-in account), lower case, for data that is kept by
     * address only (stock alerts).
     *
     * @return list<string>
     */
    public static function emailsOf(Customer $customer): array
    {
        $customer->loadMissing('account');
        $emails = [$customer->email, $customer->account?->email];

        return array_values(array_unique(array_map(mb_strtolower(...), array_filter($emails, static fn (?string $email): bool => is_string($email) && trim($email) !== ''))));
    }

    /**
     * The id of the person's sign-in account, or null.
     */
    public static function accountId(Customer $customer): ?string
    {
        $customer->loadMissing('account');

        return $customer->account?->id;
    }

    /**
     * The number of rows a query builder delete reported (Laravel types it as mixed).
     */
    public static function count(mixed $result): int
    {
        return is_int($result) ? $result : 0;
    }

    /**
     * The string values of a plucked column, for blocker texts and id lists.
     *
     * @param  array<array-key, mixed>  $values
     * @return list<string>
     */
    public static function strings(array $values): array
    {
        return array_values(array_filter($values, is_string(...)));
    }
}
