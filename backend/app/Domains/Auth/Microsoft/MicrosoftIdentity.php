<?php

namespace App\Domains\Auth\Microsoft;

/**
 * Who signed in at Microsoft, from a checked ID token. Tenant and object id identify the account and never change;
 * the account name can change and is only for showing.
 */
final readonly class MicrosoftIdentity
{
    public function __construct(
        public string $tenantId,
        public string $objectId,
        public string $account,
        /** @var list<string> How the person signed in, as Microsoft reports it (claim `amr`); empty when it reports nothing. */
        public array $methods,
    ) {}

    /** Microsoft says a second step was done. */
    public function secondStep(): bool
    {
        return in_array('mfa', $this->methods, true);
    }
}
