<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Settings\Settings;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * Templates of an installation post (setting `installationTemplates`, ADR 0172, Melding: TAK-0361): what one unit needs in
 * articles, hours and costs, and what it costs the customer. On a quote the number of units makes a post of it. The price
 * of an article is never kept here: it is looked up for the customer of the quote. As long as nobody changed the list,
 * it holds five "Alleen werk" templates without hours. A template can have choice fields (Melding: TAK-0367): the articles are
 * then chosen on the quote, and the time comes from the article in one of those fields.
 *
 * @phpstan-import-type Part from InstallationInput
 * @phpstan-import-type Post from InstallationInput
 * @phpstan-import-type Choice from InstallationInput
 * @phpstan-import-type Fact from ArticleFacts
 *
 * @phpstan-type InstallationTemplate array{id: string, name: string, kind: 'materiaal_werk'|'werk', unit: string, unit_minutes_hundredths: int|null, unit_amount_cents: int|null, parts: list<Part>, choices: list<Choice>, time_choice: string|null, show_contents: bool}
 */
final class InstallationTemplates
{
    public const string KEY = 'installationTemplates';

    public const int MAX_TEMPLATES = 100;

    public const int MAX_PARTS = 60;

    public const array UNITS = ['zone', 'stuk', 'm', 'm²', 'dag', 'klus'];

    /** @var list<array{id: string, name: string, unit: string, cost?: string}> */
    private const array DEFAULTS = [
        ['id' => 'sleuven-maken', 'name' => 'Sleuven maken', 'unit' => 'm'],
        ['id' => 'sleuven-herstellen', 'name' => 'Sleuven herstellen', 'unit' => 'm'],
        ['id' => 'sleuvenfrees', 'name' => 'Gebruik sleuvenfrees', 'unit' => 'dag', 'cost' => 'Sleuvenfrees'],
        ['id' => 'straatwerk-openen', 'name' => 'Straatwerk openen', 'unit' => 'm²'],
        ['id' => 'straatwerk-herstellen', 'name' => 'Straatwerk herstellen', 'unit' => 'm²'],
    ];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @return list<InstallationTemplate>
     */
    public function all(): array
    {
        if (! $this->settings->isStored(self::KEY)) {
            $defaults = [];
            foreach (self::DEFAULTS as $default) {
                $defaults[] = [
                    'id' => $default['id'], 'name' => $default['name'], 'kind' => 'werk', 'unit' => $default['unit'], 'unit_minutes_hundredths' => null, 'unit_amount_cents' => null,
                    'parts' => isset($default['cost']) ? [InstallationInput::part(['key' => 'machine', 'kind' => 'kosten', 'description' => $default['cost'], 'unit' => $default['unit']])] : [],
                    'choices' => [], 'time_choice' => null, 'show_contents' => false,
                ];
            }

            return $defaults;
        }
        $templates = [];
        $raw = $this->settings->array(self::KEY)['templates'] ?? [];
        foreach (is_array($raw) ? $raw : [] as $entry) {
            $template = is_array($entry) ? self::clean($entry) : null;
            if ($template !== null) {
                $templates[] = $template;
            }
        }

        return $templates;
    }

    /**
     * @return InstallationTemplate|null
     */
    public function find(string $id): ?array
    {
        foreach ($this->all() as $template) {
            if ($template['id'] === $id) {
                return $template;
            }
        }

        return null;
    }

    /**
     * Saves one template: the same id replaces it. Null when the name is missing, taken by another template or the list is full.
     *
     * @param  array<array-key, mixed>  $input
     * @param  bool  $keepPrices  for someone who does not see the prices: the stored ones stay
     * @return InstallationTemplate|null
     */
    public function save(array $input, bool $keepPrices = false): ?array
    {
        $template = self::clean($input);
        $templates = $this->all();
        if ($template === null) {
            return null;
        }
        $place = count($templates);
        foreach ($templates as $index => $existing) {
            if ($existing['id'] === $template['id']) {
                $place = $index;
                $template = $keepPrices ? self::withPricesOf($template, $existing) : $template;
            } elseif (mb_strtolower($existing['name']) === mb_strtolower($template['name'])) {
                return null;
            }
        }
        if ($place >= self::MAX_TEMPLATES) {
            return null;
        }
        $templates[$place] = $template;
        $this->settings->set(self::KEY, ['templates' => $templates]);

        return $template;
    }

    /**
     * @param  InstallationTemplate  $template
     * @param  InstallationTemplate  $stored
     * @return InstallationTemplate
     */
    private static function withPricesOf(array $template, array $stored): array
    {
        $prices = array_column($stored['parts'], 'unit_price_cents', 'key');

        return [
            ...$template, 'unit_amount_cents' => $template['choices'] === [] ? $stored['unit_amount_cents'] : null,
            'parts' => array_map(static fn (array $part): array => $part['kind'] === 'kosten' ? [...$part, 'unit_price_cents' => $prices[$part['key']] ?? 0] : $part, $template['parts']),
        ];
    }

    /**
     * @return InstallationTemplate|null the removed template
     */
    public function remove(string $id): ?array
    {
        $removed = $this->find($id);
        if ($removed !== null) {
            $rest = array_filter($this->all(), static fn (array $template): bool => $template['id'] !== $id);
            $this->settings->set(self::KEY, ['templates' => array_values($rest)]);
        }

        return $removed;
    }

    /**
     * The post for a number of units. With choice fields it starts with one combination of the default articles; their
     * name, price and time come from $facts, the prices of the fixed articles are not in it yet.
     *
     * @param  InstallationTemplate  $template
     * @param  array<string, Fact>  $facts
     * @return Post
     */
    public static function post(array $template, int $quantityHundredths, array $facts = []): array
    {
        $row = $template['choices'] === [] ? null : Str::lower(Str::random(10));
        $parts = [];
        foreach ($template['choices'] as $choice) {
            $fact = $facts[$choice['default_article_id'] ?? ''] ?? null;
            if ($fact !== null) {
                $parts[] = [
                    'kind' => 'artikel', 'article_id' => $fact['id'], 'code' => $fact['code'], 'description' => $fact['name'], 'unit' => $fact['unit'], 'unit_price_cents' => $fact['unit_price_cents'],
                    'minutes_hundredths' => $fact['minutes_hundredths'], 'quantity_hundredths' => $choice['quantity_hundredths'], 'choice' => $choice['key'],
                ];
            }
        }

        return InstallationInput::post([
            'kind' => $template['kind'],
            'quantity_hundredths' => $quantityHundredths,
            'unit' => $template['unit'],
            'unit_minutes_hundredths' => $template['unit_minutes_hundredths'],
            'amount_cents' => $template['unit_amount_cents'] === null ? null : Money::mulDiv($template['unit_amount_cents'], $quantityHundredths, 100),
            'parts' => array_map(static fn (array $part): array => [
                ...$part, 'key' => null, 'row' => $row, 'per_unit_hundredths' => $part['quantity_hundredths'],
                'quantity_hundredths' => Money::mulDiv($part['quantity_hundredths'], $quantityHundredths, 100),
            ], [...$parts, ...$template['parts']]),
            'choices' => $template['choices'],
            'time_choice' => $template['time_choice'],
            'show_contents' => $template['show_contents'],
            'rows' => $row === null ? [] : [['key' => $row, 'quantity_hundredths' => $quantityHundredths]],
        ]);
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return InstallationTemplate|null
     */
    private static function clean(array $raw): ?array
    {
        $name = is_string($raw['name'] ?? null) ? trim(mb_substr($raw['name'], 0, 120)) : '';
        if ($name === '') {
            return null;
        }
        $post = InstallationInput::post($raw);
        $unit = $raw['unit'] ?? null;
        $amount = $raw['unit_amount_cents'] ?? null;
        $id = $raw['id'] ?? null;

        return [
            'id' => is_string($id) && preg_match('/^[a-z0-9-]{4,40}$/', $id) === 1 ? $id : (string) Str::uuid(),
            'name' => $name,
            'kind' => $post['kind'],
            'unit' => is_string($unit) && in_array($unit, self::UNITS, true) ? $unit : 'klus',
            'unit_minutes_hundredths' => $post['unit_minutes_hundredths'],
            // With choice fields the price follows from what is chosen.
            'unit_amount_cents' => is_int($amount) && $post['choices'] === [] ? max(0, min(1_000_000_000, $amount)) : null,
            'parts' => array_map(static fn (array $part): array => $part['kind'] === 'artikel' ? [...$part, 'unit_price_cents' => 0, 'price_manual' => false] : $part, array_slice($post['parts'], 0, self::MAX_PARTS)),
            'choices' => $post['choices'],
            'time_choice' => $post['time_choice'],
            'show_contents' => $post['show_contents'],
        ];
    }
}
