<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Articles\InstallationTimes;
use App\Domains\Invoices\InvoiceMath;
use App\Domains\Quotes\LineDiscount;
use App\Domains\Quotes\QuoteRefused;
use App\Domains\Quotes\QuoteSettings;
use App\Support\Money;

/**
 * Works out an Installatie quote (ADR 0172): the hours and amount of every post, the correction on labour and the travel
 * costs, and puts the result in the unit prices of the lines. After this the quote is an ordinary quote: a post is one
 * line with quantity 1, so the totals, VAT, PDF, invoice and public page know nothing of what is behind it.
 *
 * Hours are counted once: a part in its post, a material line in the labour post that links it, else in the labour line
 * the quote makes itself.
 *
 * @phpstan-import-type Post from InstallationInput
 * @phpstan-import-type Part from InstallationInput
 * @phpstan-import-type Block from InstallationInput
 * @phpstan-import-type QuotingSettings from QuoteSettings
 *
 * @phpstan-type PartCalc array{amount_cents: int, minutes_hundredths: int, labour_cents?: int, total_cents?: int}
 * @phpstan-type PostCalc array{normal_minutes_hundredths: int, expected_minutes_hundredths: int, material_cents: int, labour_cents: int, correction_cents: int, other_cents: int, calculated_cents: int, other_labour_cents: int, difference_cents: int, missing: int, parts: array<string, PartCalc>, rows: array<string, PartCalc>}
 * @phpstan-type WorkLine array{key: string, article_id: string|null, code: string|null, description: string, quantity_hundredths: int, unit: string|null, unit_price_cents: int, base_unit_price_cents: int|null, price_manual: bool, discount_type: string, discount_bp: int, discount_cents: int, vat_rate: int, section: string, optional: bool, selected: bool, note: string|null, note_checked: bool, minutes_hundredths: int|null, time_manual: bool, prefab: bool, post: Post|null, calc?: PostCalc}
 * @phpstan-type Planning array{onsite_minutes_hundredths: int, travel_minutes_hundredths: int, total_minutes_hundredths: int, days: int, installers: int}
 * @phpstan-type Result array{hourly_rate_cents: int, loose: array{amount_cents: int, minutes_hundredths: int}|null, normal_minutes_hundredths: int, expected_minutes_hundredths: int, labour_cents: int, missing: int, km_rate_missing: bool, unplaced: array{count: int, amount_cents: int, minutes_hundredths: int, parts: array<string, PartCalc>}, travel: array{amount_cents: int, days: int, vans: int, installers: int, km_hundredths: int, minutes_hundredths: int, km_rate_cents: int, hour_rate_cents: int, km_cents: int, hours_cents: int}, own_crew_result: array<string, int>, crew_prices: list<array{installers: int, days: int, price_cents: int}>, planning: Planning}
 */
final class InstallationCalculator
{
    /** The line the quote makes itself for travel costs as a separate line. */
    public const string TRAVEL_KEY = 'reiskosten';

    /** The labour post the quote makes itself for material lines with a time that no labour post links (Melding: TAK-0362). */
    public const string LOOSE_LABOUR_KEY = 'arbeid-materiaal';

    /** The lines the quote makes itself: worked out again on every save, never taken from a draft. */
    public const array OWN_KEYS = [self::TRAVEL_KEY, self::LOOSE_LABOUR_KEY];

    /** Above this a post is a typing error, and the sums would leave the range of whole numbers. */
    private const int MAX_CENTS = 1_000_000_000;

    public function __construct(private readonly InstallationTimes $times) {}

    /**
     * @param  list<WorkLine>  $lines  with the price before travel in unit_price_cents
     * @param  Block  $block
     * @param  QuotingSettings  $settings
     * @return array{lines: list<WorkLine>, block: Block, result: Result}
     *
     * @throws QuoteRefused
     */
    public function apply(array $lines, array $block, array $settings, string $discountType, int $discountBp, int $discountCents): array
    {
        [$lines, $block] = $this->withArticleTimes($lines, $block);
        $rate = $block['hourly_rate_cents'] ?? $settings['hourly_rate_cents'];
        $loose = self::looseLabour($lines, $settings['vat_rate']);
        $lines = self::posts($loose === null ? $lines : [...$lines, $loose], $rate, $block['correction_bp']);

        $normal = 0;
        $expected = 0;
        $labour = 0;
        $missing = 0;
        foreach ($lines as $line) {
            if ($line['optional'] && ! $line['selected']) {
                continue;
            }
            if (isset($line['calc'])) {
                $normal += $line['calc']['normal_minutes_hundredths'];
                $expected += $line['calc']['expected_minutes_hundredths'];
                $labour += $line['calc']['labour_cents'] + $line['calc']['correction_cents'];
                $missing += $line['calc']['missing'];
            } elseif (self::isHourLine($line)) {
                $normal += $line['quantity_hundredths'] * 60;
                $expected += $line['quantity_hundredths'] * 60;
                $labour += LineDiscount::amount($line);
            } elseif ($line['section'] === 'materiaal' && $line['article_id'] !== null && $line['minutes_hundredths'] === null) {
                $missing++;
            }
        }

        self::within('deze offerte', $expected, 0);

        $travel = $block['travel'];
        $km = $travel['km_hundredths'] ?? 0;
        $minutes = $travel['minutes_hundredths'] ?? 0;
        $kmRate = $settings['km_rate_cents'] ?? 0;
        $hourRate = $settings['travel_rate_cents'] ?? $settings['hourly_rate_cents'];
        $installers = $travel['installers'] ?? $settings['default_installers'];
        $workMinutes = TravelCosts::workMinutes($settings['day_hours_hundredths'] * 60, $minutes, $settings['travel_in_day']);
        // The price counts all hours; only the planning leaves the time in the workshop out.
        $onsite = max(0, $expected - ($block['workshop_minutes_hundredths'] ?? 0));
        $allInWorkshop = $onsite === 0 && $expected > 0;
        $plan = static fn (int $people, ?int $days, ?int $vans, ?int $work = null): array => TravelCosts::plan($work ?? $expected, $people, $days, $vans, $workMinutes, $settings['installers_per_van'], $km, $minutes, $kmRate, $hourRate);
        $planned = $plan($installers, $travel['days'], $travel['vans']);
        $amount = $travel['mode'] === 'niet' ? 0 : $planned['total_cents'];
        // With only options there is no line to spread over: the travel becomes its own line, or nobody would pay it.
        $spreads = $travel['mode'] === 'verdelen' && array_any($lines, TravelCosts::carries(...));
        if ($spreads && $amount > 0) {
            $spread = TravelCosts::spread($lines, $amount, $discountType, $discountBp, $discountCents);
            foreach ($lines as $index => $line) {
                $lines[$index]['base_unit_price_cents'] = $line['unit_price_cents'];
                $lines[$index]['unit_price_cents'] = $spread[$index] ?? $line['unit_price_cents'];
            }
        }
        if (! $spreads && $amount > 0) {
            $lines[] = self::travelLine($amount, $settings['vat_rate']);
        }

        // Read after the travel costs, so the screen shows the amount the customer reads.
        $own = array_find($lines, static fn (array $line): bool => $line['key'] === self::LOOSE_LABOUR_KEY);

        $crew = CrewCosts::of($block['own_crew'], $expected, $workMinutes, $settings['installers_per_van'], $km, $minutes, $kmRate, $settings['hourly_cost_cents']);
        $crewPrices = [];
        foreach ([1, 2, 3] as $people) {
            $other = $plan($people, null, null);
            $crewPrices[] = ['installers' => $people, 'days' => $other['days'], 'price_cents' => $labour + ($travel['mode'] === 'niet' ? 0 : $other['total_cents'])];
        }

        return ['lines' => $lines, 'block' => $block, 'result' => [
            'hourly_rate_cents' => $rate,
            'loose' => $own === null ? null : ['amount_cents' => LineDiscount::amount($own), 'minutes_hundredths' => $own['calc']['expected_minutes_hundredths'] ?? 0],
            'normal_minutes_hundredths' => $normal,
            'expected_minutes_hundredths' => $expected,
            'labour_cents' => $labour,
            'missing' => $missing,
            'km_rate_missing' => $settings['km_rate_cents'] === null,
            'unplaced' => self::unplaced($block['unplaced'], $rate),
            'travel' => [
                'amount_cents' => $amount, 'days' => $planned['days'], 'vans' => $planned['vans'], 'installers' => $planned['installers'],
                'km_hundredths' => $km, 'minutes_hundredths' => $minutes, 'km_rate_cents' => $kmRate, 'hour_rate_cents' => $hourRate,
                'km_cents' => $planned['km_cents'], 'hours_cents' => $planned['hours_cents'],
            ],
            'own_crew_result' => [...$crew, 'price_cents' => $labour + $amount, 'margin_cents' => $labour + $amount - $crew['cost_cents']],
            'crew_prices' => $crewPrices,
            'planning' => self::planning($onsite, $installers, $allInWorkshop ? 0 : $travel['days'] ?? $plan($installers, null, null, $onsite)['days'], $minutes),
        ]];
    }

    /**
     * The travel as it was worked out for a quote, or null without one.
     *
     * @param  array<string, mixed>|null  $installation
     * @return array<string, int>|null
     */
    public static function travelOf(?array $installation): ?array
    {
        $result = $installation['result'] ?? null;
        $travel = is_array($result) ? ($result['travel'] ?? null) : null;
        if (! is_array($travel)) {
            return null;
        }
        $whole = [];
        foreach ($travel as $key => $value) {
            if (is_int($value)) {
                $whole[(string) $key] = $value;
            }
        }

        return $whole;
    }

    /**
     * How long the job takes on site, with the travel there and back of every working day (Melding: TAK-0411, TAK-0417).
     * Several installers work at the same time, so their hours are divided; they travel together, so the travel is not.
     *
     * @return Planning
     */
    private static function planning(int $onsite, int $installers, int $days, int $travelMinutes): array
    {
        $installers = max(1, $installers);
        $travel = $days * $travelMinutes;

        return [
            'onsite_minutes_hundredths' => $onsite, 'travel_minutes_hundredths' => $travel,
            'total_minutes_hundredths' => Money::mulDiv($onsite, 1, $installers) + $travel, 'days' => $days, 'installers' => $installers,
        ];
    }

    /**
     * The planning of a stored quote; one from before it existed gets it from the hours and days that were worked out then.
     *
     * @param  array<string, mixed>|null  $installation
     * @return Planning|null
     */
    public static function planningOf(?array $installation): ?array
    {
        $result = $installation['result'] ?? null;
        $travel = self::travelOf($installation);
        if (! is_array($result) || $travel === null) {
            return null;
        }
        $stored = [];
        foreach (is_array($result['planning'] ?? null) ? $result['planning'] : [] as $key => $value) {
            if (is_int($value)) {
                $stored[$key] = $value;
            }
        }
        $expected = is_int($result['expected_minutes_hundredths'] ?? null) ? $result['expected_minutes_hundredths'] : 0;

        return self::planning($stored['onsite_minutes_hundredths'] ?? $expected, $stored['installers'] ?? $travel['installers'] ?? 1, $stored['days'] ?? $travel['days'] ?? 0, $travel['minutes_hundredths'] ?? 0);
    }

    /**
     * An old labour line with hours as quantity: it counts in the hours, but it is not a post.
     *
     * @param  array{section: string, unit?: string|null, post?: array<string, mixed>|null, ...}  $line
     */
    public static function isHourLine(array $line): bool
    {
        return $line['section'] === 'arbeid' && ($line['post'] ?? null) === null && self::isHourUnit((string) ($line['unit'] ?? ''));
    }

    public static function isHourUnit(string $unit): bool
    {
        return preg_match('/^(uur|uren|u)$/i', trim($unit)) === 1;
    }

    /**
     * Times that were not typed on this quote follow the article.
     *
     * @param  list<WorkLine>  $lines
     * @param  Block  $block
     * @return array{0: list<WorkLine>, 1: Block}
     */
    private function withArticleTimes(array $lines, array $block): array
    {
        $ids = [];
        foreach ($lines as $line) {
            if ($line['section'] === 'materiaal' && $line['article_id'] !== null) {
                $ids[] = $line['article_id'];
            }
            foreach ($line['post']['parts'] ?? [] as $part) {
                $ids[] = $part['article_id'];
            }
        }
        foreach ($block['unplaced'] as $part) {
            $ids[] = $part['article_id'];
        }
        $times = $this->times->forArticles(array_values(array_filter($ids, is_string(...))));
        $timed = static function (array $parts) use ($times): array {
            /** @var list<Part> $parts */
            return array_map(static fn (array $part): array => $part['article_id'] === null || $part['time_manual']
                ? $part : [...$part, 'minutes_hundredths' => $times[$part['article_id']]['minutes_hundredths'] ?? null], $parts);
        };
        foreach ($lines as $index => $line) {
            if ($line['section'] === 'materiaal' && $line['article_id'] !== null && ! $line['time_manual']) {
                $lines[$index]['minutes_hundredths'] = $times[$line['article_id']]['minutes_hundredths'] ?? null;
            }
            if ($line['post'] !== null) {
                $lines[$index]['post'] = [...$line['post'], 'parts' => $timed($line['post']['parts'])];
            }
        }

        return [$lines, [...$block, 'unplaced' => $timed($block['unplaced'])]];
    }

    /**
     * @param  list<WorkLine>  $lines
     * @return list<WorkLine>
     *
     * @throws QuoteRefused
     */
    private static function posts(array $lines, int $rate, int $correctionBp): array
    {
        $byKey = [];
        foreach ($lines as $line) {
            if ($line['section'] === 'materiaal') {
                $byKey[$line['key']] = $line;
            }
        }
        $correctable = [];
        foreach ($lines as $index => $line) {
            $post = $line['post'];
            if ($post === null) {
                continue;
            }
            $combined = $post['rows'] !== [];
            $normal = $post['unit_minutes_hundredths'] === null || $combined ? 0 : Money::mulDiv($post['quantity_hundredths'] ?? 100, $post['unit_minutes_hundredths'], 100);
            $material = 0;
            $other = 0;
            $missing = 0;
            $calcs = [];
            $waiting = array_column($post['rows'], 'quantity_hundredths', 'key');
            foreach ($post['parts'] as $part) {
                $calcs[$part['key']] = self::partCalc($part);
                if ($combined && $part['kind'] === 'artikel' && $part['row'] !== null) {
                    // The set of a combination has one time: that of the article in the field the time depends on.
                    $decides = $part['choice'] === $post['time_choice'] && isset($waiting[$part['row']]);
                    $minutes = $decides ? Money::mulDiv($waiting[$part['row']], $part['minutes_hundredths'] ?? $post['unit_minutes_hundredths'] ?? 0, 100) : 0;
                    if ($decides) {
                        unset($waiting[$part['row']]);
                        $missing += $part['minutes_hundredths'] === null ? 1 : 0;
                    }
                    $calcs[$part['key']]['minutes_hundredths'] = $minutes;
                    $material += $calcs[$part['key']]['amount_cents'];
                    $normal += $minutes;

                    continue;
                }
                if ($part['kind'] === 'arbeid') {
                    $normal += $calcs[$part['key']]['minutes_hundredths'];

                    continue;
                }
                $cents = $calcs[$part['key']]['amount_cents'];
                if ($part['kind'] === 'kosten') {
                    $other += $cents;

                    continue;
                }
                $material += $cents;
                // A post with its own time per unit (template) counts that time instead of the times of its articles.
                if ($combined || $post['unit_minutes_hundredths'] === null) {
                    $normal += $calcs[$part['key']]['minutes_hundredths'];
                    $missing += $part['minutes_hundredths'] === null ? 1 : 0;
                }
            }
            $rows = [];
            foreach ($post['rows'] as $row) {
                // A combination without a choice in that field yet counts the default time.
                $minutes = Money::mulDiv($waiting[$row['key']] ?? 0, $post['unit_minutes_hundredths'] ?? 0, 100);
                $normal += $minutes;
                $rows[$row['key']] = ['amount_cents' => 0, 'minutes_hundredths' => $minutes];
            }
            foreach ($post['parts'] as $part) {
                if ($part['row'] !== null && isset($rows[$part['row']])) {
                    $rows[$part['row']]['amount_cents'] += $part['kind'] === 'arbeid' ? 0 : $calcs[$part['key']]['amount_cents'];
                    $rows[$part['row']]['minutes_hundredths'] += $calcs[$part['key']]['minutes_hundredths'];
                }
            }
            $attributed = 0;
            foreach ($post['parts'] as $part) {
                // The times of articles do not count next to a time per unit; a part shows only the labour that is in the amount.
                $calc = $calcs[$part['key']];
                $minutes = $part['kind'] === 'artikel' && ! $combined && $post['unit_minutes_hundredths'] !== null ? 0 : $calc['minutes_hundredths'];
                $cents = Money::mulDiv($minutes, $rate, 6000);
                $calcs[$part['key']] = [...$calc, 'labour_cents' => $cents, 'total_cents' => $calc['amount_cents'] + $cents];
                $attributed += $minutes;
            }
            $links = [];
            foreach ($post['links'] as $key) {
                // Linked once: the first labour post that names a material line counts its time. The customer chooses options
                // after the price is fixed, so a fixed post never takes the time of an option, and an optional post always
                // does, whether the option is on now or not (Melding: TAK-0443).
                if (isset($byKey[$key]) && ($line['optional'] || ! $byKey[$key]['optional'])) {
                    $links[] = $key;
                    $normal += Money::mulDiv($byKey[$key]['quantity_hundredths'], $byKey[$key]['minutes_hundredths'] ?? 0, 100);
                    unset($byKey[$key]);
                }
            }
            $expected = $post['expected_minutes_hundredths'] ?? $normal;
            self::within($line['description'], max($normal, $expected), $material + $other);
            $labour = Money::mulDiv($expected, $rate, 6000);
            self::within($line['description'], 0, $material + $other + $labour);
            $lines[$index]['post'] = [...$post, 'links' => $links, 'expected_basis_hundredths' => $post['expected_minutes_hundredths'] === null ? null : ($post['expected_basis_hundredths'] ?? $normal)];
            $lines[$index]['quantity_hundredths'] = 100;
            $lines[$index]['unit'] = null;
            $lines[$index]['article_id'] = null;
            $lines[$index]['code'] = null;
            $lines[$index]['calc'] = [
                'normal_minutes_hundredths' => $normal, 'expected_minutes_hundredths' => $expected, 'material_cents' => $material, 'labour_cents' => $labour,
                'correction_cents' => 0, 'other_cents' => $other, 'calculated_cents' => $material + $labour + $other,
                'other_labour_cents' => Money::mulDiv($normal - $attributed, $rate, 6000), 'difference_cents' => 0, 'missing' => $missing, 'parts' => $calcs, 'rows' => $rows,
            ];
            if ($post['amount_cents'] === null && $labour !== 0) {
                $correctable[$index] = $labour;
            }
            $lines[$index]['unit_price_cents'] = $post['amount_cents'] ?? $lines[$index]['calc']['calculated_cents'];
        }
        if ($correctionBp !== 0 && $correctable !== []) {
            $total = Money::mulDiv(array_sum($correctable), $correctionBp, Money::WHOLE_BP);
            $shares = InvoiceMath::rateShares($total, $correctable, $correctionBp, Money::WHOLE_BP);
            foreach ($lines as $index => $line) {
                $share = $shares[$index] ?? 0;
                if (isset($line['calc']) && $share !== 0) {
                    $lines[$index]['calc'] = [...$line['calc'], 'correction_cents' => $share, 'calculated_cents' => $line['calc']['calculated_cents'] + $share];
                    $lines[$index]['unit_price_cents'] = $line['unit_price_cents'] + $share;
                }
            }
        }
        foreach ($lines as $index => $line) {
            if (isset($line['calc'])) {
                $calc = $line['calc'];
                // What the parts leave open: typed hours, the correction, a typed amount and rounding.
                $lines[$index]['calc'] = [...$calc, 'difference_cents' => $line['unit_price_cents'] - array_sum(array_column($calc['parts'], 'total_cents')) - $calc['other_labour_cents']];
            }
        }

        return $lines;
    }

    /**
     * @throws QuoteRefused
     */
    private static function within(string $what, int $minutes, int $cents): void
    {
        if (abs($minutes) > InstallationInput::MAX_MINUTES || abs($cents) > self::MAX_CENTS) {
            throw QuoteRefused::text('too_large', ['what' => '"'.mb_substr($what, 0, 80).'"'], 422, field: 'lines');
        }
    }

    /**
     * @param  Part  $part
     * @return PartCalc
     */
    private static function partCalc(array $part): array
    {
        return [
            'amount_cents' => $part['kind'] === 'arbeid' ? 0 : InvoiceMath::lineAmount($part['quantity_hundredths'], $part['unit_price_cents']),
            'minutes_hundredths' => $part['kind'] === 'kosten' ? 0 : Money::mulDiv($part['quantity_hundredths'], $part['minutes_hundredths'] ?? 0, 100),
        ];
    }

    /**
     * What is not placed under a post yet: never part of the quote, only told to the employee.
     *
     * @param  list<Part>  $parts
     * @return array{count: int, amount_cents: int, minutes_hundredths: int, parts: array<string, PartCalc>}
     */
    private static function unplaced(array $parts, int $rate): array
    {
        $calcs = [];
        $amount = 0;
        $minutes = 0;
        foreach ($parts as $part) {
            $calc = self::partCalc($part);
            self::within($part['description'], $calc['minutes_hundredths'], $calc['amount_cents']);
            // The amount of a row that waits holds its labour too: that is what the quote misses without it.
            $calc['amount_cents'] += Money::mulDiv($calc['minutes_hundredths'], $rate, 6000);
            $calcs[$part['key']] = $calc;
            $amount += $calc['amount_cents'];
            $minutes += $calc['minutes_hundredths'];
        }

        return ['count' => count($parts), 'amount_cents' => $amount, 'minutes_hundredths' => $minutes, 'parts' => $calcs];
    }

    /**
     * The labour of material lines with an installation time that no labour post links. Not next to an hour line: those
     * hours were typed for the whole job. Options stay out of both: this line is fixed, so the customer would pay the work
     * of an option that is declined.
     *
     * @param  list<WorkLine>  $lines
     * @return WorkLine|null
     */
    private static function looseLabour(array $lines, int $vatRate): ?array
    {
        $linked = [];
        foreach ($lines as $line) {
            if (self::isHourLine($line) && ! $line['optional']) {
                return null;
            }
            array_push($linked, ...($line['post']['links'] ?? []));
        }
        $keys = [];
        foreach ($lines as $line) {
            if ($line['section'] !== 'materiaal' || $line['optional'] || ($line['minutes_hundredths'] ?? 0) === 0 || in_array($line['key'], $linked, true)) {
                continue;
            }
            $keys[] = $line['key'];
        }

        return $keys !== [] ? self::ownLine(self::LOOSE_LABOUR_KEY, 'Arbeid', 'arbeid', 0, $vatRate, [...InstallationInput::post(['kind' => 'werk']), 'links' => $keys]) : null;
    }

    /**
     * @return WorkLine
     */
    private static function travelLine(int $amount, int $vatRate): array
    {
        return self::ownLine(self::TRAVEL_KEY, 'Reiskosten', 'overig', $amount, $vatRate);
    }

    /**
     * @param  Post|null  $post
     * @return WorkLine
     */
    private static function ownLine(string $key, string $name, string $section, int $amount, int $vatRate, ?array $post = null): array
    {
        return [
            'key' => $key, 'article_id' => null, 'code' => null, 'description' => $name, 'quantity_hundredths' => 100, 'unit' => null,
            'unit_price_cents' => $amount, 'base_unit_price_cents' => null, 'price_manual' => false, 'discount_type' => 'pct', 'discount_bp' => 0, 'discount_cents' => 0,
            'vat_rate' => $vatRate, 'section' => $section, 'optional' => false, 'selected' => false, 'note' => null, 'note_checked' => false,
            'minutes_hundredths' => null, 'time_manual' => false, 'prefab' => false, 'post' => $post,
        ];
    }
}
