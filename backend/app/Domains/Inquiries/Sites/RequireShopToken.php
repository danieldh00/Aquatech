<?php

namespace App\Domains\Inquiries\Sites;

use App\Support\ApiToken\RequireHashedApiToken;

/** Gate for the aanvragen of the site Aquatechshop: bearer token, 60 calls a minute; see RequireHashedApiToken. */
final class RequireShopToken extends RequireHashedApiToken
{
    protected const string BUCKET = 'inquiries-shop';

    public function __construct(ShopToken $token)
    {
        parent::__construct($token);
    }
}
