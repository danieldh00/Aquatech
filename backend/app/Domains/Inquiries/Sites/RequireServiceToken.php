<?php

namespace App\Domains\Inquiries\Sites;

use App\Support\ApiToken\RequireHashedApiToken;

/** Gate for the aanvragen of the site Aquatechservice: bearer token, 60 calls a minute; see RequireHashedApiToken. */
final class RequireServiceToken extends RequireHashedApiToken
{
    protected const string BUCKET = 'inquiries-service';

    public function __construct(ServiceToken $token)
    {
        parent::__construct($token);
    }
}
