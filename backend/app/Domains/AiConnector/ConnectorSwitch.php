<?php

namespace App\Domains\AiConnector;

use App\Domains\Settings\Modules;

/**
 * Whether the AI connection is switched on for the organisation (module `ai-koppeling`).
 */
final class ConnectorSwitch
{
    public const string MODULE = 'ai-koppeling';

    public function isOn(): bool
    {
        return app(Modules::class)->isOn(self::MODULE);
    }
}
