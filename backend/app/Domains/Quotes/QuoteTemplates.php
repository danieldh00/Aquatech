<?php

namespace App\Domains\Quotes;

use App\Domains\Invoices\Http\InvoiceData;
use App\Domains\Invoices\Http\InvoiceRequest;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Settings\Settings;
use Illuminate\Support\Str;

/**
 * The quote templates of the organisation (setting `quoteTemplates`, ADR 0112): fixed texts (introduction, terms) and
 * standard lines a member of staff picks on a new quote instead of typing them. Same limits as the old app
 * (hub/backend/src/verkoop/quote-templates.js): at most 30 templates with a unique name (capitals do not count) and 60
 * lines each. A line in a template has no internal note and is never chosen by the customer. Money in cents, quantity
 * in hundredths.
 *
 * @phpstan-type TemplateLine array{code: string|null, description: string, quantity_hundredths: int, unit: string|null, unit_price_cents: int, vat_rate: int, section: string, optional: bool}
 * @phpstan-type Template array{id: string, name: string, intro: string, terms: string, lines: list<TemplateLine>}
 */
final class QuoteTemplates
{
    public const string KEY = 'quoteTemplates';

    public const int MAX_TEMPLATES = 30;

    public const int MAX_LINES = 60;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return list<Template>
     */
    public function all(): array
    {
        return self::cleanList($this->settings->array(self::KEY)['templates'] ?? []);
    }

    /**
     * Saves one template: the same id or the same name replaces the existing one, else it is added.
     *
     * @param  array<array-key, mixed>  $input
     * @return array{template?: Template, error?: string} error is `invalid_template` or `too_many`
     */
    public function save(array $input): array
    {
        $template = self::cleanTemplate($input);
        if ($template === null) {
            return ['error' => 'invalid_template'];
        }
        $templates = array_values(array_filter($this->all(), static fn (array $existing): bool => $existing['id'] !== $template['id']));
        $same = null;
        foreach ($templates as $index => $existing) {
            if (mb_strtolower($existing['name']) === mb_strtolower($template['name'])) {
                $same = $index;
            }
        }
        if ($same !== null) {
            $template['id'] = $templates[$same]['id'];
            $templates[$same] = $template;
        } else {
            if (count($templates) >= self::MAX_TEMPLATES) {
                return ['error' => 'too_many'];
            }
            $templates[] = $template;
        }
        $this->settings->set(self::KEY, ['templates' => $templates]);

        return ['template' => $template];
    }

    /**
     * Removes a template; quotes that used it do not change.
     *
     * @return Template|null the removed template, or null when there is none with this id
     */
    public function remove(string $id): ?array
    {
        $templates = $this->all();
        $removed = null;
        $rest = [];
        foreach ($templates as $template) {
            if ($template['id'] === $id) {
                $removed = $template;
            } else {
                $rest[] = $template;
            }
        }
        if ($removed !== null) {
            $this->settings->set(self::KEY, ['templates' => $rest]);
        }

        return $removed;
    }

    /**
     * A template as the API returns it (quantity as decimal text).
     *
     * @param  Template  $template
     * @return array<string, mixed>
     */
    public static function view(array $template): array
    {
        return [
            'id' => $template['id'], 'name' => $template['name'], 'intro' => $template['intro'], 'terms' => $template['terms'],
            'lines' => array_map(static fn (array $line): array => [
                'code' => $line['code'], 'description' => $line['description'], 'quantity' => InvoiceData::quantity($line['quantity_hundredths']),
                'unit' => $line['unit'], 'unit_price_cents' => $line['unit_price_cents'], 'vat_rate' => $line['vat_rate'],
                'section' => $line['section'], 'optional' => $line['optional'],
            ], $template['lines']),
        ];
    }

    /**
     * The old setting (euros, `qty`, `price`, `vat`) in the form of this app, for the take-over.
     *
     * @return list<Template>
     */
    public static function fromOld(mixed $old): array
    {
        $templates = [];
        foreach (is_array($old) && is_array($old['templates'] ?? null) ? $old['templates'] : [] as $template) {
            if (! is_array($template)) {
                continue;
            }
            $lines = [];
            foreach (is_array($template['lines'] ?? null) ? $template['lines'] : [] as $line) {
                if (! is_array($line)) {
                    continue;
                }
                $lines[] = [
                    'code' => $line['code'] ?? null, 'description' => $line['description'] ?? null,
                    'quantity_hundredths' => is_numeric($line['qty'] ?? null) ? (int) round((float) $line['qty'] * 100) : 100,
                    'unit' => $line['unit'] ?? null, 'unit_price_cents' => is_numeric($line['price'] ?? null) ? (int) round((float) $line['price'] * 100) : 0,
                    'vat_rate' => is_numeric($line['vat'] ?? null) ? (int) $line['vat'] : 21, 'section' => $line['section'] ?? null,
                    'optional' => ($line['optional'] ?? false) === true,
                ];
            }
            $templates[] = [...$template, 'lines' => $lines];
        }

        return self::cleanList($templates);
    }

    /**
     * @return list<Template>
     */
    public static function cleanList(mixed $raw): array
    {
        $seen = [];
        $templates = [];
        foreach (is_array($raw) ? $raw : [] as $entry) {
            $template = self::cleanTemplate($entry);
            if ($template === null || isset($seen[mb_strtolower($template['name'])])) {
                continue;
            }
            $seen[mb_strtolower($template['name'])] = true;
            $templates[] = $template;
            if (count($templates) >= self::MAX_TEMPLATES) {
                break;
            }
        }

        return $templates;
    }

    /**
     * One template; null without a name or without content (no text and no line).
     *
     * @return Template|null
     */
    public static function cleanTemplate(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $name = trim(self::text($raw['name'] ?? null, 80));
        $intro = self::text($raw['intro'] ?? null, 4000);
        $terms = self::text($raw['terms'] ?? null, 6000);
        $lines = [];
        foreach (array_slice(is_array($raw['lines'] ?? null) ? array_values($raw['lines']) : [], 0, self::MAX_LINES) as $line) {
            $clean = self::cleanLine($line);
            if ($clean !== null) {
                $lines[] = $clean;
            }
        }
        if ($name === '' || (trim($intro) === '' && trim($terms) === '' && $lines === [])) {
            return null;
        }
        $id = is_string($raw['id'] ?? null) && preg_match('/^[a-z0-9-]{8,40}$/', $raw['id']) === 1 ? $raw['id'] : (string) Str::uuid();

        return ['id' => $id, 'name' => $name, 'intro' => $intro, 'terms' => $terms, 'lines' => $lines];
    }

    /**
     * @return TemplateLine|null
     */
    private static function cleanLine(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }
        $description = trim(self::text($raw['description'] ?? null, 500));
        if ($description === '') {
            return null;
        }
        $quantity = $raw['quantity_hundredths'] ?? null;
        if (! is_int($quantity) && is_string($raw['quantity'] ?? null)) {
            $quantity = InvoiceRequest::hundredths($raw['quantity']);
        }
        $price = $raw['unit_price_cents'] ?? null;
        $vat = $raw['vat_rate'] ?? null;
        $section = $raw['section'] ?? null;
        $code = trim(self::text($raw['code'] ?? null, 40));
        $unit = trim(self::text($raw['unit'] ?? null, 12));

        return [
            'code' => $code === '' ? null : $code,
            'description' => $description,
            'quantity_hundredths' => is_int($quantity) ? max(-1_000_000_000, min(1_000_000_000, $quantity)) : 100,
            'unit' => $unit === '' ? null : $unit,
            'unit_price_cents' => is_int($price) ? max(-1_000_000_000, min(1_000_000_000, $price)) : 0,
            'vat_rate' => is_int($vat) && in_array($vat, InvoiceMath::VAT_RATES, true) ? $vat : 21,
            'section' => is_string($section) && array_key_exists($section, Quote::SECTIONS) ? $section : 'materiaal',
            'optional' => ($raw['optional'] ?? false) === true,
        ];
    }

    private static function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr($value, 0, $length) : '';
    }
}
