<?php

namespace App\Domains\Klanten\PersonData;

use App\Domains\Klanten\Customer;

/**
 * A domain that holds personal data of a customer (invoices, orders, quotes, work orders, ...) lets the person's
 * rights under the AVG reach it by implementing this interface and tagging itself with
 * `$this->app->tag(MySource::class, PersonDataSource::TAG)` in a service provider. The Klanten domain does not know
 * these domains: the export and the erasure ask every tagged source.
 */
interface PersonDataSource
{
    public const string TAG = 'klanten.person-data-source';

    /**
     * The tables whose personal data this source exports and erases. A convention test requires every table with a
     * personal-data column (name, e-mail, phone, address, ...) to be covered by a source or explicitly exempted.
     *
     * @return list<string>
     */
    public function tables(): array;

    /**
     * What this domain knows of the person, as sheets for the access export (Excel). Reads only.
     *
     * @return list<PersonSheet>
     */
    public function sheets(Customer $customer): array;

    /**
     * Reasons, in Dutch, why the person cannot be erased now (for example open orders). Empty when nothing stops it.
     *
     * @return list<string>
     */
    public function blockers(Customer $customer): array;

    /**
     * Ids of debtors that must stay as they are because of the retention duty (final invoices are kept for seven
     * years). The debtor of the customer is anonymised unless one of the sources keeps it.
     *
     * @return list<string>
     */
    public function retainedDebtorIds(Customer $customer): array;

    /**
     * Anonymises or deletes the personal data of the person in this domain, and keeps what the retention duty
     * protects. Runs inside one database transaction of the caller, before the customer record itself is erased, so
     * the customer's own e-mail address and account are still readable here.
     *
     * @return array<string, int> a count per kind of thing that was anonymised, deleted or (`kept_...`) kept
     */
    public function anonymize(Customer $customer): array;
}
