<?php

namespace App\Domains\Inquiries\Sites;

use App\Support\ApiToken\HashedApiToken;

/** The bearer token with which the site Aquatechservice passes on its aanvragen (ADR 0191). It can only add one, never read. */
final class ServiceToken extends HashedApiToken
{
    protected const string SETTING = 'inquiriesServiceApi';

    public const string CACHE_KEY = 'inquiries-service:hash';

    protected const string COPY_FILE = 'inquiries-service-token.sha256';
}
