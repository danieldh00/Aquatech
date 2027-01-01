<?php

namespace App\Domains\Website\Http;

use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'website';
}
