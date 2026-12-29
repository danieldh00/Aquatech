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
        /** Microsoft says a second step was done (claim `amr` holds `mfa`). */
        public bool $secondStep,
    ) {}
}
