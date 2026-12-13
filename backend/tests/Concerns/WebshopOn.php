<?php

namespace Tests\Concerns;

use App\Domains\Settings\Settings;

/**
 * Switches the webshop and ordering on (Beheer > Modules) before each test. Both are off by default, and while they are
 * off the shop API refuses writing (Settings\ModuleRoutes). Laravel calls setUpWebshopOn after the database is ready.
 */
trait WebshopOn
{
    protected function setUpWebshopOn(): void
    {
        app(Settings::class)->set('modules', ['webshop' => true, 'webshop-bestellen' => true]);
    }
}
