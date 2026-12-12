<?php

namespace App\Domains\Articles\Labels;

use App\Domains\Settings\Settings;
use Illuminate\Support\Str;

/**
 * The label templates of the organisation (Beheer > Etiketten, ADR 0111): size of the label, kind of barcode and what
 * is printed on it, in the internal setting `labelTemplates`. Without templates the two usual rolls for a Zebra printer
 * apply. `clean` is the one place that decides what a valid template is, also for the take-over of the old setting.
 *
 * @phpstan-type Template array{key: string, name: string, width_mm: float, height_mm: float, barcode: string, show_name: bool, show_code: bool, show_price: bool, price: string}
 * @phpstan-type Config array{templates: list<Template>, default_key: string}
 */
final class LabelTemplates
{
    public const string KEY = 'labelTemplates';

    public const int MAX_TEMPLATES = 10;

    public const int MIN_MM = 15;

    public const int MAX_MM = 150;

    /** @var list<string> */
    public const array BARCODES = ['auto', 'ean', 'code128'];

    /** @var list<array<string, mixed>> */
    private const array DEFAULTS = [
        ['key' => 'zebra-57x32', 'name' => 'Zebra 57 × 32 mm', 'width_mm' => 57, 'height_mm' => 32],
        ['key' => 'zebra-102x51', 'name' => 'Zebra 102 × 51 mm', 'width_mm' => 102, 'height_mm' => 51],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return Config
     */
    public function config(): array
    {
        $stored = $this->settings->array(self::KEY);

        return self::clean($stored === [] ? ['templates' => self::DEFAULTS] : $stored);
    }

    /**
     * @param  array<mixed>  $input
     */
    public function save(array $input): void
    {
        $this->settings->set(self::KEY, self::clean($input));
    }

    /**
     * Cleans a configuration (new snake_case fields; the old camelCase fields of the old app are read too): at most ten
     * templates, a name, a size of 15 to 150 mm in half millimetres, a unique key, and a default that exists.
     *
     * @param  array<mixed>  $input
     * @return Config
     */
    public static function clean(array $input): array
    {
        $given = is_array($input['templates'] ?? null) && $input['templates'] !== [] ? array_values($input['templates']) : self::DEFAULTS;
        $templates = [];
        $seen = [];
        foreach (array_slice($given, 0, self::MAX_TEMPLATES) as $entry) {
            $entry = is_array($entry) ? $entry : [];
            $name = is_string($entry['name'] ?? null) ? trim((string) preg_replace('/[\x00-\x1f\x7f]/u', '', $entry['name'])) : '';
            $name = $name === '' ? 'Etiket' : mb_substr($name, 0, 60);
            $base = self::keyOf(is_string($entry['key'] ?? null) ? $entry['key'] : '') ?: (self::keyOf($name) ?: 'etiket');
            $key = $base;
            for ($suffix = 2; isset($seen[$key]); $suffix++) {
                $key = $base.'-'.$suffix;
            }
            $seen[$key] = true;
            $templates[] = [
                'key' => $key,
                'name' => $name,
                'width_mm' => self::size($entry['width_mm'] ?? $entry['widthMm'] ?? null, 57),
                'height_mm' => self::size($entry['height_mm'] ?? $entry['heightMm'] ?? null, 32),
                'barcode' => in_array($entry['barcode'] ?? null, self::BARCODES, true) ? (string) $entry['barcode'] : 'auto',
                'show_name' => ($entry['show_name'] ?? $entry['showName'] ?? true) !== false,
                'show_code' => ($entry['show_code'] ?? $entry['showCode'] ?? true) !== false,
                'show_price' => ($entry['show_price'] ?? $entry['showPrice'] ?? true) !== false,
                'price' => ($entry['price'] ?? null) === 'excl' ? 'excl' : 'incl',
            ];
        }
        $default = $input['default_key'] ?? $input['defaultKey'] ?? null;
        $defaultIndex = $input['defaultIndex'] ?? null;
        if (is_int($defaultIndex) && isset($templates[$defaultIndex])) {
            $default = $templates[$defaultIndex]['key'];
        }
        $keys = array_column($templates, 'key');

        return ['templates' => $templates, 'default_key' => is_string($default) && in_array($default, $keys, true) ? $default : $keys[0]];
    }

    /** A key: lower case letters, digits and dashes. */
    private static function keyOf(string $name): string
    {
        return mb_substr(trim((string) preg_replace('/[^a-z0-9]+/', '-', Str::lower(Str::ascii($name))), '-'), 0, 40);
    }

    /** A size in mm within the limits, on half a millimetre. */
    private static function size(mixed $value, float $fallback): float
    {
        if (! is_numeric($value)) {
            return $fallback;
        }

        return min((float) self::MAX_MM, max((float) self::MIN_MM, round((float) $value * 2) / 2));
    }
}
