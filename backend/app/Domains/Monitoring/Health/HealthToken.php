<?php

namespace App\Domains\Monitoring\Health;

use App\Support\ApiToken\HashedApiToken;

/**
 * The bearer token of the health API (Melding: TAK-0314): setting `healthApi`, made in Beheer > Systeem > Bewaking.
 * Storage, caching and the constant-time check are in HashedApiToken.
 */
final class HealthToken extends HashedApiToken
{
    protected const string SETTING = 'healthApi';

    public const string CACHE_KEY = 'health-api:hash';

    protected const string COPY_FILE = 'health-api-token.sha256';
}
