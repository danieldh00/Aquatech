<?php

namespace App\Domains\Quotes\Installation;

use Illuminate\Support\Str;

/**
 * The stored shapes behind an Installatie quote (ADR 0172), made clean from any array (request, database, template):
 * a post on a quote line, its parts, and the installation block of the quote. Quantities and minutes are whole numbers
 * in hundredths, money in cents, percentages in basis points. Unknown keys never survive.
 *
 * A post from a template with choice fields (Melding: TAK-0367) keeps those fields in `choices` and one entry in `rows` per
 * combination; the chosen articles are ordinary parts that name their row and field, with the quantity per unit.
 *
 * `show_contents` of a post lets the customer read the articles in it, `hidden` leaves one out (PostContents, Melding: TAK-0410).
 *
 * `prefab` marks an article that is prepared in the workshop, `workshop_minutes_hundredths` of the block is the part of the expected
 * time that is spent there (Melding: TAK-0417). Both are for the planning only and never change a price.
 *
 * @phpstan-type Choice array{key: string, name: string, category_id: string|null, article_ids: list<string>, default_article_id: string|null, quantity_hundredths: int}
 * @phpstan-type Row array{key: string, quantity_hundredths: int}
 * @phpstan-type Part array{key: string, kind: 'artikel'|'kosten'|'arbeid', article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, unit_price_cents: int, price_manual: bool, minutes_hundredths: int|null, time_manual: bool, note: string|null, plan_key: string|null, row: string|null, choice: string|null, per_unit_hundredths: int|null, hidden: bool, prefab: bool}
 * @phpstan-type Post array{kind: 'materiaal_werk'|'werk', situation: string|null, situation_text: string|null, quantity_hundredths: int|null, unit: string|null, unit_minutes_hundredths: int|null, expected_minutes_hundredths: int|null, expected_basis_hundredths: int|null, reason: string|null, amount_cents: int|null, links: list<string>, parts: list<Part>, choices: list<Choice>, time_choice: string|null, rows: list<Row>, show_contents: bool}
 * @phpstan-type Travel array{mode: 'verdelen'|'regel'|'niet', km_hundredths: int|null, minutes_hundredths: int|null, manual: bool, installers: int|null, days: int|null, vans: int|null}
 * @phpstan-type Helper array{key: string, name: string, cost_rate_cents: int, tempo_pct: int, days: int|null}
 * @phpstan-type Company array{key: string, name: string, hourly: bool, amount_cents: int, hours_hundredths: int, travel_cents: int}
 * @phpstan-type Crew array{helpers: list<Helper>, companies: list<Company>}
 * @phpstan-type Block array{hourly_rate_cents: int|null, correction_bp: int, workshop_minutes_hundredths: int|null, travel: Travel, own_crew: Crew, unplaced: list<Part>, plan: array<string, int>}
 */
final class InstallationInput
{
    public const int MAX_PARTS = 200;

    public const int MAX_CHOICES = 10;

    public const int MAX_CHOICE_ARTICLES = 100;

    public const int MAX_ROWS = 50;

    public const int MAX_CREW = 20;

    public const int MAX_MINUTES = 60_000_000;

    public const array SITUATIONS = ['gazon' => 'Gazon', 'border' => 'Border', 'bestrating' => 'Bestrating', 'anders' => 'Anders'];

    /**
     * @param  array<array-key, mixed>  $raw
     * @return Post
     */
    public static function post(array $raw): array
    {
        $kind = ($raw['kind'] ?? null) === 'werk' ? 'werk' : 'materiaal_werk';
        $situation = $raw['situation'] ?? null;
        $links = [];
        foreach (is_array($raw['links'] ?? null) ? $raw['links'] : [] as $link) {
            if (is_string($link) && $link !== '' && ! in_array($link, $links, true)) {
                $links[] = mb_substr($link, 0, 40);
            }
        }
        $choices = $kind === 'werk' ? [] : self::choices($raw['choices'] ?? null);
        $rows = $choices === [] ? [] : self::rows($raw['rows'] ?? null);
        $fields = array_column($choices, 'key');
        $rowKeys = array_column($rows, 'key');
        // A part belongs to a combination only as long as that row exists.
        $parts = array_map(static fn (array $part): array => in_array($part['row'], $rowKeys, true)
            ? [...$part, 'choice' => in_array($part['choice'], $fields, true) ? $part['choice'] : null]
            : [...$part, 'row' => null, 'choice' => null, 'per_unit_hundredths' => null], self::parts($raw['parts'] ?? null));

        return [
            'kind' => $kind,
            'situation' => is_string($situation) && array_key_exists($situation, self::SITUATIONS) ? $situation : null,
            'situation_text' => self::text($raw['situation_text'] ?? null, 300),
            'quantity_hundredths' => $rows === [] ? self::int($raw['quantity_hundredths'] ?? null, 0, 100_000_000) : min(100_000_000, array_sum(array_column($rows, 'quantity_hundredths'))),
            'unit' => self::text($raw['unit'] ?? null, 12),
            'unit_minutes_hundredths' => self::int($raw['unit_minutes_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'expected_minutes_hundredths' => self::int($raw['expected_minutes_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'expected_basis_hundredths' => self::int($raw['expected_basis_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'reason' => self::text($raw['reason'] ?? null, 300),
            'amount_cents' => self::int($raw['amount_cents'] ?? null, -1_000_000_000, 1_000_000_000),
            'links' => array_slice($links, 0, self::MAX_PARTS),
            // Work only: no articles.
            'parts' => $kind === 'werk' ? array_values(array_filter($parts, static fn (array $part): bool => $part['kind'] !== 'artikel')) : $parts,
            'choices' => $choices,
            'time_choice' => in_array($raw['time_choice'] ?? null, $fields, true) ? $raw['time_choice'] : ($fields[0] ?? null),
            'rows' => $rows,
            'show_contents' => ($raw['show_contents'] ?? false) === true,
        ];
    }

    /**
     * The choice fields of a template: a name, where to choose from (a category or a list of articles), the default and
     * the quantity per unit.
     *
     * @return list<Choice>
     */
    public static function choices(mixed $raw): array
    {
        $choices = [];
        foreach (is_array($raw) ? array_slice(array_values($raw), 0, self::MAX_CHOICES) : [] as $entry) {
            $name = is_array($entry) ? self::text($entry['name'] ?? null, 60) : null;
            if (! is_array($entry) || $name === null) {
                continue;
            }
            $key = self::key($entry['key'] ?? null);
            $articles = is_array($entry['article_ids'] ?? null) ? array_filter($entry['article_ids'], static fn (mixed $id): bool => is_string($id) && Str::isUuid($id)) : [];
            $category = self::uuid($entry['category_id'] ?? null);
            $choices[] = [
                'key' => in_array($key, array_column($choices, 'key'), true) ? self::key(null) : $key,
                'name' => $name,
                'category_id' => $category,
                'article_ids' => $category === null ? array_slice(array_values(array_unique($articles)), 0, self::MAX_CHOICE_ARTICLES) : [],
                'default_article_id' => self::uuid($entry['default_article_id'] ?? null),
                'quantity_hundredths' => self::int($entry['quantity_hundredths'] ?? null, 0, 100_000_000) ?? 100,
            ];
        }

        return $choices;
    }

    /**
     * @return list<Row>
     */
    private static function rows(mixed $raw): array
    {
        $rows = [];
        foreach (is_array($raw) ? array_slice(array_values($raw), 0, self::MAX_ROWS) : [] as $entry) {
            $key = is_array($entry) ? self::key($entry['key'] ?? null) : '';
            if (is_array($entry) && ! in_array($key, array_column($rows, 'key'), true)) {
                $rows[] = ['key' => $key, 'quantity_hundredths' => self::int($entry['quantity_hundredths'] ?? null, 0, 100_000_000) ?? 0];
            }
        }

        return $rows;
    }

    /**
     * @return list<Part>
     */
    public static function parts(mixed $raw): array
    {
        $parts = [];
        $keys = [];
        foreach (is_array($raw) ? array_slice(array_values($raw), 0, self::MAX_PARTS) : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $part = self::part($entry);
            if ($part['description'] === '') {
                continue;
            }
            if (isset($keys[$part['key']])) {
                $part['key'] = self::key(null);
            }
            $keys[$part['key']] = true;
            $parts[] = $part;
        }

        return $parts;
    }

    /**
     * @param  array<array-key, mixed>  $raw
     * @return Part
     */
    public static function part(array $raw): array
    {
        $kind = match ($raw['kind'] ?? null) {
            'kosten' => 'kosten', 'arbeid' => 'arbeid', default => 'artikel',
        };

        return [
            'key' => self::key($raw['key'] ?? null),
            'kind' => $kind,
            'article_id' => $kind === 'artikel' ? self::uuid($raw['article_id'] ?? null) : null,
            'code' => $kind === 'artikel' ? self::text($raw['code'] ?? null, 40) : null,
            'description' => (string) self::text($raw['description'] ?? null, 500),
            'quantity_hundredths' => self::int($raw['quantity_hundredths'] ?? null, 0, 100_000_000) ?? 100,
            'unit' => self::text($raw['unit'] ?? null, 12),
            'unit_price_cents' => $kind === 'arbeid' ? 0 : (self::int($raw['unit_price_cents'] ?? null, 0, 1_000_000_000) ?? 0),
            'price_manual' => ($raw['price_manual'] ?? false) === true,
            'minutes_hundredths' => $kind === 'kosten' ? null : self::int($raw['minutes_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'time_manual' => ($raw['time_manual'] ?? false) === true || $kind === 'arbeid',
            'note' => self::text($raw['note'] ?? null, 300),
            'plan_key' => self::text($raw['plan_key'] ?? null, 80),
            'row' => self::text($raw['row'] ?? null, 40),
            'choice' => self::text($raw['choice'] ?? null, 40),
            'per_unit_hundredths' => self::int($raw['per_unit_hundredths'] ?? null, 0, 100_000_000),
            'hidden' => ($raw['hidden'] ?? false) === true,
            'prefab' => $kind === 'artikel' && ($raw['prefab'] ?? false) === true,
        ];
    }

    /**
     * The installation block of a quote; an empty array gives the defaults of a new quote.
     *
     * @param  array<array-key, mixed>  $raw
     * @return Block
     */
    public static function block(array $raw): array
    {
        $travel = is_array($raw['travel'] ?? null) ? $raw['travel'] : [];
        $crew = is_array($raw['own_crew'] ?? null) ? $raw['own_crew'] : [];

        return [
            'hourly_rate_cents' => self::int($raw['hourly_rate_cents'] ?? null, 0, 10_000_000),
            'correction_bp' => self::int($raw['correction_bp'] ?? null, -10_000, 100_000) ?? 0,
            'workshop_minutes_hundredths' => self::int($raw['workshop_minutes_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'travel' => [
                'mode' => match ($travel['mode'] ?? null) {
                    'regel' => 'regel', 'verdelen' => 'verdelen', default => 'niet',
                },
                'km_hundredths' => self::int($travel['km_hundredths'] ?? null, 0, 1_000_000),
                'minutes_hundredths' => self::int($travel['minutes_hundredths'] ?? null, 0, 288_000),
                'manual' => ($travel['manual'] ?? false) === true,
                'installers' => self::int($travel['installers'] ?? null, 1, 20),
                'days' => self::int($travel['days'] ?? null, 0, 1000),
                'vans' => self::int($travel['vans'] ?? null, 0, 20),
            ],
            'own_crew' => ['helpers' => self::helpers($crew['helpers'] ?? null), 'companies' => self::companies($crew['companies'] ?? null)],
            'unplaced' => self::parts($raw['unplaced'] ?? null),
            'plan' => self::planQuantities($raw['plan'] ?? null),
        ];
    }

    /**
     * What the plan asked at the last take-over, per plan key in hundredths: the base for "Bijwerken uit plan".
     *
     * @return array<string, int>
     */
    private static function planQuantities(mixed $raw): array
    {
        $quantities = [];
        foreach (is_array($raw) ? $raw : [] as $key => $quantity) {
            if (is_int($quantity)) {
                $quantities[mb_substr((string) $key, 0, 80)] = $quantity;
            }
        }

        return $quantities;
    }

    /**
     * @return list<Helper>
     */
    public static function helpers(mixed $raw): array
    {
        $helpers = [];
        foreach (is_array($raw) ? array_slice(array_values($raw), 0, self::MAX_CREW) : [] as $entry) {
            $name = is_array($entry) ? self::text($entry['name'] ?? null, 80) : null;
            if (! is_array($entry) || $name === null) {
                continue;
            }
            $helpers[] = [
                'key' => self::key($entry['key'] ?? null), 'name' => $name,
                'cost_rate_cents' => self::int($entry['cost_rate_cents'] ?? null, 0, 10_000_000) ?? 0,
                'tempo_pct' => self::int($entry['tempo_pct'] ?? null, 0, 100) ?? 50,
                'days' => self::int($entry['days'] ?? null, 0, 1000),
            ];
        }

        return $helpers;
    }

    /**
     * @return list<Company>
     */
    private static function companies(mixed $raw): array
    {
        $companies = [];
        foreach (is_array($raw) ? array_slice(array_values($raw), 0, self::MAX_CREW) : [] as $entry) {
            $name = is_array($entry) ? self::text($entry['name'] ?? null, 80) : null;
            if (! is_array($entry) || $name === null) {
                continue;
            }
            $companies[] = [
                'key' => self::key($entry['key'] ?? null), 'name' => $name, 'hourly' => ($entry['hourly'] ?? false) === true,
                'amount_cents' => self::int($entry['amount_cents'] ?? null, 0, 1_000_000_000) ?? 0,
                'hours_hundredths' => self::int($entry['hours_hundredths'] ?? null, 0, 1_000_000) ?? 0,
                'travel_cents' => self::int($entry['travel_cents'] ?? null, 0, 100_000_000) ?? 0,
            ];
        }

        return $companies;
    }

    private static function key(mixed $value): string
    {
        return is_string($value) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $value) === 1 ? $value : Str::lower(Str::random(10));
    }

    private static function uuid(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? $value : null;
    }

    private static function int(mixed $value, int $min, int $max): ?int
    {
        return is_int($value) ? max($min, min($max, $value)) : null;
    }

    private static function text(mixed $value, int $length): ?string
    {
        $text = is_string($value) ? trim(mb_substr($value, 0, $length)) : '';

        return $text === '' ? null : $text;
    }
}
