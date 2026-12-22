<?php

namespace App\Domains\Quotes\Installation;

use Illuminate\Support\Str;

/**
 * The stored shapes behind an Installatie quote (ADR 0172), made clean from any array (request, database, template):
 * a post on a quote line, its parts, and the installation block of the quote. Quantities and minutes are whole numbers
 * in hundredths, money in cents, percentages in basis points. Unknown keys never survive.
 *
 * @phpstan-type Part array{key: string, kind: 'artikel'|'kosten'|'arbeid', article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, unit_price_cents: int, price_manual: bool, minutes_hundredths: int|null, time_manual: bool, note: string|null, plan_key: string|null}
 * @phpstan-type Post array{kind: 'materiaal_werk'|'werk', situation: string|null, situation_text: string|null, quantity_hundredths: int|null, unit: string|null, unit_minutes_hundredths: int|null, expected_minutes_hundredths: int|null, expected_basis_hundredths: int|null, reason: string|null, amount_cents: int|null, links: list<string>, parts: list<Part>}
 * @phpstan-type Travel array{mode: 'verdelen'|'regel'|'niet', km_hundredths: int|null, minutes_hundredths: int|null, manual: bool, installers: int|null, days: int|null, vans: int|null}
 * @phpstan-type Helper array{key: string, name: string, cost_rate_cents: int, tempo_pct: int, days: int|null}
 * @phpstan-type Company array{key: string, name: string, hourly: bool, amount_cents: int, hours_hundredths: int, travel_cents: int}
 * @phpstan-type Crew array{helpers: list<Helper>, companies: list<Company>}
 * @phpstan-type Block array{hourly_rate_cents: int|null, correction_bp: int, travel: Travel, own_crew: Crew, unplaced: list<Part>, plan: array<string, int>}
 */
final class InstallationInput
{
    public const int MAX_PARTS = 200;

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
        $parts = self::parts($raw['parts'] ?? null);

        return [
            'kind' => $kind,
            'situation' => is_string($situation) && array_key_exists($situation, self::SITUATIONS) ? $situation : null,
            'situation_text' => self::text($raw['situation_text'] ?? null, 300),
            'quantity_hundredths' => self::int($raw['quantity_hundredths'] ?? null, 0, 100_000_000),
            'unit' => self::text($raw['unit'] ?? null, 12),
            'unit_minutes_hundredths' => self::int($raw['unit_minutes_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'expected_minutes_hundredths' => self::int($raw['expected_minutes_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'expected_basis_hundredths' => self::int($raw['expected_basis_hundredths'] ?? null, 0, self::MAX_MINUTES),
            'reason' => self::text($raw['reason'] ?? null, 300),
            'amount_cents' => self::int($raw['amount_cents'] ?? null, -1_000_000_000, 1_000_000_000),
            'links' => array_slice($links, 0, self::MAX_PARTS),
            // Work only: no articles.
            'parts' => $kind === 'werk' ? array_values(array_filter($parts, static fn (array $part): bool => $part['kind'] !== 'artikel')) : $parts,
        ];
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
        $articleId = $raw['article_id'] ?? null;

        return [
            'key' => self::key($raw['key'] ?? null),
            'kind' => $kind,
            'article_id' => $kind === 'artikel' && is_string($articleId) && Str::isUuid($articleId) ? $articleId : null,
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
