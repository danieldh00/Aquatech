<?php

namespace App\Domains\Klanten\PersonData;

/**
 * A guest orders in the webshop without a customer card (Melding: TAK-0334), so the person cannot be found by customer.
 * A domain that holds personal data of such a guest lets the rights under the AVG reach it by e-mail address: it
 * implements this interface and tags itself with `$this->app->tag(MySource::class, GuestDataSource::TAG)`. Same rules as
 * PersonDataSource: what the retention duty protects (final invoices) is kept.
 */
interface GuestDataSource
{
    public const string TAG = 'klanten.guest-data-source';

    /**
     * What this domain knows of the guest, as sheets for the access export. Reads only.
     *
     * @param  string  $email  lower case
     * @return list<PersonSheet>
     */
    public function sheets(string $email): array;

    /**
     * Reasons, in Dutch, why the guest cannot be erased now (an order that is not shipped or cancelled yet).
     *
     * @param  string  $email  lower case
     * @return list<string>
     */
    public function blockers(string $email): array;

    /**
     * Anonymises or deletes the personal data of the guest in this domain, keeping what the retention duty protects.
     * Runs inside one database transaction of the caller.
     *
     * @param  string  $email  lower case
     * @return array<string, int> a count per kind of thing (`kept_...` = kept)
     */
    public function anonymize(string $email): array;
}
