<?php

namespace App\Domains\Klanten\PersonData;

use App\Domains\Klanten\Customer;

/**
 * Optional next to PersonDataSource: a domain that wants to say something before the person is erased, without stopping it
 * (Melding: TAK-0531), such as an invoice that is still open.
 */
interface PersonDataWarnings
{
    /**
     * What to know before erasing, in Dutch. Empty when there is nothing to say.
     *
     * @return list<string>
     */
    public function warnings(Customer $customer): array;
}
