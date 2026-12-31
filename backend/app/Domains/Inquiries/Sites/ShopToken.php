<?php

namespace App\Domains\Inquiries\Sites;

use App\Support\ApiToken\HashedApiToken;

/** The bearer token with which the site Aquatechshop passes on its aanvragen (ADR 0191). It can only add one, never read. */
final class ShopToken extends HashedApiToken
{
    protected const string SETTING = 'inquiriesShopApi';

    public const string CACHE_KEY = 'inquiries-shop:hash';

    protected const string COPY_FILE = 'inquiries-shop-token.sha256';
}
