<?php

namespace App\Domains\Settings;

/**
 * The colour theme (Beheer > Kleuren): three colours that override the variables of frontend/public/huisstijl.css.
 * Only colours that differ from the default are stored (setting `theme`). White text sits on the main colour and on
 * the action colour (buttons), so both need a contrast of at least 4.5:1 with white (WCAG AA); the accent colour
 * only draws borders and has no requirement.
 */
final class Theme
{
    /** Field => [CSS variable, default as in huisstijl.css, minimal contrast with white]. */
    public const array FIELDS = [
        'navy' => ['--at-navy', '#172f5e', 4.5],
        'green' => ['--at-green', '#137a41', 4.5],
        'teal' => ['--at-teal', '#2cb0c0', 0.0],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The colours as they apply: the stored choice, completed with the defaults.
     *
     * @return array<string, string>
     */
    public function colors(): array
    {
        $stored = $this->settings->array('theme');
        $colors = [];
        foreach (self::FIELDS as $field => [, $default]) {
            $colors[$field] = Colors::hex($stored[$field] ?? null) ?? $default;
        }

        return $colors;
    }

    /**
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        return array_map(static fn (array $field): string => $field[1], self::FIELDS);
    }

    /** The contrast problem of a colour for a field, or null when it is fine. */
    public static function problem(string $field, string $color): ?string
    {
        $minimum = self::FIELDS[$field][2] ?? 0.0;
        $ratio = Colors::contrast($color, Colors::WHITE);
        if ($minimum <= 0.0 || $ratio >= $minimum) {
            return null;
        }

        return SettingsText::get('theme_too_light', [
            'ratio' => number_format($ratio, 1, ',', ''),
            'minimum' => number_format($minimum, 1, ',', ''),
        ]);
    }

    /**
     * Stores a choice that was validated before; a colour equal to the default is not stored.
     *
     * @param  array<string, string>  $colors  field => #rrggbb
     */
    public function save(array $colors): void
    {
        $own = [];
        foreach (self::defaults() as $field => $default) {
            $color = Colors::hex($colors[$field] ?? null);
            if ($color !== null && $color !== $default) {
                $own[$field] = $color;
            }
        }
        if ($own === []) {
            $this->settings->forget('theme');

            return;
        }
        $this->settings->set('theme', $own);
    }

    /** The stylesheet that overrides huisstijl.css; empty for the default theme. */
    public function css(): string
    {
        $colors = $this->colors();
        if ($colors === self::defaults()) {
            return '';
        }
        $lines = [];
        foreach (self::FIELDS as $field => [$variable]) {
            $lines[] = "  {$variable}: {$colors[$field]};";
        }

        return ":root {\n".implode("\n", $lines)."\n}\n";
    }
}
