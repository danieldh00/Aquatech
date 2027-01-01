<?php

use App\Domains\Website\WebsiteServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    WebsiteServiceProvider::class,
];
