<?php

namespace App\Domains\Klanten\Http;

/**
 * Input for a new customer. Without sign-in: an invitation is a separate step on the customer card.
 */
final class StoreCustomerRequest extends CustomerRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return $this->customerRules(null, null);
    }
}
