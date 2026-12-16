<?php

namespace App\Domains\Webshop;

use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;

/**
 * The measurement IDs of the shop (setting `shopMeasurement`): the Google Analytics 4 ID (G-...) and the Microsoft
 * Clarity project ID. Whether each tool is on is the module switch (Beheer > Modules, one truth); the shop only gets an ID
 * when its module is on, so nothing loads when it is off. The shop keeps its consent banner as before.
 */
final class MeasurementSettings
{
    public const string KEY = 'shopMeasurement';

    /** Google Analytics 4 measurement ID. */
    public const string ANALYTICS_PATTERN = '/^G-[A-Z0-9]{4,12}$/';

    /** Microsoft Clarity project ID. */
    public const string CLARITY_PATTERN = '/^[a-z0-9]{8,12}$/';

    public function __construct(private readonly Settings $settings, private readonly Modules $modules) {}

    /**
     * The saved IDs (empty string = not set).
     *
     * @return array{analytics_id: string, clarity_id: string}
     */
    public function ids(): array
    {
        $stored = $this->settings->array(self::KEY);
        $analytics = $stored['analytics_id'] ?? '';
        $clarity = $stored['clarity_id'] ?? '';

        return ['analytics_id' => is_string($analytics) ? $analytics : '', 'clarity_id' => is_string($clarity) ? $clarity : ''];
    }

    /** Saves the IDs; the caller has validated them (empty clears one). */
    public function save(string $analyticsId, string $clarityId): void
    {
        $this->settings->set(self::KEY, ['analytics_id' => $analyticsId, 'clarity_id' => $clarityId]);
    }

    /**
     * What the shop may load: an ID only when its module is on and the ID is set.
     *
     * @return array{analytics_id: string|null, clarity_id: string|null}
     */
    public function forShop(): array
    {
        $ids = $this->ids();

        return [
            'analytics_id' => $ids['analytics_id'] !== '' && $this->modules->isOn('webshop-analytics') ? $ids['analytics_id'] : null,
            'clarity_id' => $ids['clarity_id'] !== '' && $this->modules->isOn('webshop-clarity') ? $ids['clarity_id'] : null,
        ];
    }
}
