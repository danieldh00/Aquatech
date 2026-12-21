<?php

namespace App\Domains\Monitoring\Health;

use App\Support\ApiToken\RequireHashedApiToken;

/** Gate of the health API (Melding: TAK-0314); see RequireHashedApiToken. */
final class RequireHealthToken extends RequireHashedApiToken
{
    protected const string BUCKET = 'health-api';

    public function __construct(HealthToken $token)
    {
        parent::__construct($token);
    }
}
