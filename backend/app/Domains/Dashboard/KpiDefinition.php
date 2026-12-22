<?php

namespace App\Domains\Dashboard;

/**
 * One fixed KPI of the dashboard of administrators. `module` is the module that must be on, `rights` the rights the
 * viewer needs next to `rapportages.inzien`, `route` the screen of the SPA the tile links to, `periodic` whether it follows the
 * chosen period and `enabled` whether it is on until the administrator chooses otherwise.
 */
final readonly class KpiDefinition
{
    /**
     * @param  list<string>  $rights
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public string $module,
        public array $rights,
        public string $route,
        public bool $periodic = false,
        public bool $enabled = false,
    ) {}
}
