<?php

namespace App\Domains\Webshop;

use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;

/**
 * The measurement IDs of the shop (setting `shopMeasurement`): Google Analytics 4 (G-...), Microsoft Clarity, Google Ads
 * (AW-... with the label of the purchase conversion) and Google Tag Manager (GTM-...). Whether each tool is on is the module
 * switch (Beheer > Modules, one truth); the shop only gets an ID when its module is on, so nothing loads when it is off.
 */
final class MeasurementSettings
{
    public const string KEY = 'shopMeasurement';

    /** Google Analytics 4 measurement ID. */
    public const string ANALYTICS_PATTERN = '/^G-[A-Z0-9]{4,12}$/D';

    /** Microsoft Clarity project ID. */
    public const string CLARITY_PATTERN = '/^[a-z0-9]{8,12}$/D';

    /** Google Ads tag ID. */
    public const string ADS_PATTERN = '/^AW-[0-9]{6,14}$/D';

    /** The label of a Google Ads conversion action. */
    public const string ADS_LABEL_PATTERN = '/^[A-Za-z0-9_-]{6,40}$/D';

    /** Google Tag Manager container ID. */
    public const string TAG_MANAGER_PATTERN = '/^GTM-[A-Z0-9]{4,12}$/D';

    /** The fields of the setting. */
    private const array FIELDS = ['analytics_id', 'clarity_id', 'ads_id', 'ads_label', 'tag_manager_id'];

    /** The module of each tool, by the name of its state in the API. */
    private const array MODULES = ['analytics_on' => 'webshop-analytics', 'clarity_on' => 'webshop-clarity', 'ads_on' => 'webshop-ads', 'tag_manager_on' => 'webshop-tagmanager'];

    public function __construct(private readonly Settings $settings, private readonly Modules $modules) {}

    /**
     * The saved IDs (empty string = not set).
     *
     * @return array{analytics_id: string, clarity_id: string, ads_id: string, ads_label: string, tag_manager_id: string}
     */
    public function ids(): array
    {
        $stored = $this->settings->array(self::KEY);
        $text = static fn (string $field): string => is_string($stored[$field] ?? null) ? $stored[$field] : '';

        return [
            'analytics_id' => $text('analytics_id'), 'clarity_id' => $text('clarity_id'),
            'ads_id' => $text('ads_id'), 'ads_label' => $text('ads_label'), 'tag_manager_id' => $text('tag_manager_id'),
        ];
    }

    /**
     * Saves the given IDs and leaves the others as they are; the caller has validated them (empty clears one).
     *
     * @param  array<string, string>  $ids
     */
    public function save(array $ids): void
    {
        $this->settings->set(self::KEY, [...$this->ids(), ...array_intersect_key($ids, array_flip(self::FIELDS))]);
    }

    /**
     * The IDs with whether each tool is switched on, for the settings screen.
     *
     * @return array<string, string|bool>
     */
    public function overview(): array
    {
        return [...$this->ids(), ...array_map(fn (string $module): bool => $this->modules->isOn($module), self::MODULES)];
    }

    /**
     * What the shop may load: an ID only when its module is on and the ID is set. With Tag Manager on, the shop never loads
     * Google Ads itself: the container does that, so a purchase is not counted twice. Google Ads needs both ID and label.
     *
     * @return array{analytics_id: string|null, clarity_id: string|null, ads_id: string|null, ads_label: string|null, tag_manager_id: string|null}
     */
    public function forShop(): array
    {
        $ids = $this->ids();
        $tagManager = $ids['tag_manager_id'] !== '' && $this->modules->isOn('webshop-tagmanager');
        $ads = ! $tagManager && $ids['ads_id'] !== '' && $ids['ads_label'] !== '' && $this->modules->isOn('webshop-ads');

        return [
            'analytics_id' => $ids['analytics_id'] !== '' && $this->modules->isOn('webshop-analytics') ? $ids['analytics_id'] : null,
            'clarity_id' => $ids['clarity_id'] !== '' && $this->modules->isOn('webshop-clarity') ? $ids['clarity_id'] : null,
            'ads_id' => $ads ? $ids['ads_id'] : null,
            'ads_label' => $ads ? $ids['ads_label'] : null,
            'tag_manager_id' => $tagManager ? $ids['tag_manager_id'] : null,
        ];
    }
}
