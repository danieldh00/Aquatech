<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Quotes\Installation\InstallationCalculator;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Support\Money;

/**
 * The margin of a quote in the editor (ADR 0112), internal only: per line and in total over the lines with a known
 * cost price (material with an article code and a purchase price, labour in hours at the cost per hour of the quote
 * settings); the rest is "no cost price" and does not count. Revenue is net, so after the discount: a line counts for
 * its share of the net total. Port of `QuoteCore.margin` of the old app, in whole cents and basis points; the same rule
 * for hours as the costing of a work order (WorkOrderCosting). Purchase prices never leave this class: the answer has
 * costs and margins, no prices per unit. A post of an Installatie quote (ADR 0172) costs its articles, its expected hours
 * and its other costs together; the travel of the calculation counts in the total only.
 *
 * @phpstan-import-type Part from InstallationInput
 *
 * @phpstan-type MarginLine array{section: string, code?: string|null, description: string, quantity_hundredths: int, unit?: string|null, unit_price_cents: int, optional?: bool, selected?: bool, discount_type?: string|null, discount_bp?: int|null, discount_cents?: int|null, key?: string|null, post?: array{parts: list<Part>, ...}|null, calc?: array{expected_minutes_hundredths: int, ...}}
 * @phpstan-type LineMargin array{cost_cents: int, margin_cents: int, margin_bp: int|null, low: bool}|null
 * @phpstan-type Margin array{lines: list<array{counted: bool, margin: LineMargin}>, unknown: list<string>, revenue_cents: int, cost_cents: int, travel_cost_cents: int, margin_cents: int, margin_bp: int|null, min_margin_bp: int, low: bool, known_lines: int}
 */
final class QuoteMargin
{
    public function __construct(private readonly ArticleDirectory $articles, private readonly QuoteSettings $settings) {}

    /**
     * The margin of the lines of a draft.
     *
     * @param  list<MarginLine>  $lines
     * @param  array<string, int>|null  $travel  the travel of an Installatie quote as InstallationCalculator gives it
     * @return Margin
     */
    public function of(array $lines, int $subtotalCents, int $exclCents, ?array $travel = null): array
    {
        $codes = [];
        foreach ($lines as $line) {
            $codes[] = (string) ($line['code'] ?? '');
            array_push($codes, ...array_map(static fn (array $part): string => (string) $part['code'], $line['post']['parts'] ?? []));
        }
        $codes = array_values(array_unique(array_filter($codes)));
        $costs = [];
        foreach ($this->articles->byCodes($codes) as $code => $article) {
            $costs[$code] = $article['cost_price_cents'];
        }
        $settings = $this->settings->get();

        return self::calculate($lines, $subtotalCents, $exclCents, $costs, $settings['hourly_cost_cents'], $settings['min_margin_bp'], self::travelCost($travel, $settings['hourly_cost_cents']));
    }

    /**
     * The calculation itself, without database.
     *
     * @param  list<MarginLine>  $lines
     * @param  array<string, int|null>  $costs  purchase price in cents per article code in capitals (null = unknown)
     * @return Margin
     */
    public static function calculate(array $lines, int $subtotalCents, int $exclCents, array $costs, int $hourlyCostCents, int $minMarginBp, int $travelCostCents = 0): array
    {
        $result = [];
        $unknown = [];
        $revenue = 0;
        $cost = 0;
        $known = 0;
        foreach ($lines as $line) {
            if (($line['optional'] ?? false) && ! ($line['selected'] ?? false)) {
                $result[] = ['counted' => false, 'margin' => null];

                continue;
            }
            $amount = LineDiscount::amount($line);
            $code = mb_strtoupper(trim((string) ($line['code'] ?? '')));
            $purchase = $code !== '' ? ($costs[$code] ?? null) : null;
            $lineCost = null;
            if (($line['post'] ?? null) !== null) {
                $lineCost = self::postCost($line['post']['parts'], $line['calc']['expected_minutes_hundredths'] ?? 0, $costs, $hourlyCostCents);
            } elseif (($line['key'] ?? null) === InstallationCalculator::TRAVEL_KEY) {
                // Its cost is in the total (travel_cost_cents): the same amount as when travel is spread over the lines.
                $lineCost = 0;
            } elseif ($purchase !== null) {
                $lineCost = Money::mulDiv($line['quantity_hundredths'], $purchase, 100);
            } elseif ($line['section'] === 'arbeid' && preg_match('/^(uur|uren|u)$/i', trim((string) ($line['unit'] ?? ''))) === 1 && $hourlyCostCents > 0) {
                $lineCost = Money::mulDiv($line['quantity_hundredths'], $hourlyCostCents, 100);
            }
            if ($lineCost === null) {
                if ($amount > 0) {
                    $unknown[] = $line['description'] !== '' ? $line['description'] : ($code !== '' ? $code : 'Regel');
                }
                $result[] = ['counted' => true, 'margin' => null];

                continue;
            }
            $net = $subtotalCents === 0 ? $amount : Money::mulDiv($amount, $exclCents, $subtotalCents);
            $margin = $net - $lineCost;
            $bp = $net > 0 ? (int) round($margin * Money::WHOLE_BP / $net) : null;
            $result[] = ['counted' => true, 'margin' => [
                'cost_cents' => $lineCost, 'margin_cents' => $margin, 'margin_bp' => $bp, 'low' => $minMarginBp > 0 && $bp !== null && $bp < $minMarginBp,
            ]];
            $revenue += $net;
            $cost += $lineCost;
            $known++;
        }
        $cost += $known > 0 ? $travelCostCents : 0;
        $bp = $revenue > 0 ? (int) round(($revenue - $cost) * Money::WHOLE_BP / $revenue) : null;

        return [
            'lines' => $result,
            'unknown' => $unknown,
            'revenue_cents' => $revenue,
            'cost_cents' => $cost,
            'travel_cost_cents' => $travelCostCents,
            'margin_cents' => $revenue - $cost,
            'margin_bp' => $bp,
            'min_margin_bp' => $minMarginBp,
            'low' => $minMarginBp > 0 && $bp !== null && $bp < $minMarginBp,
            'known_lines' => $known,
        ];
    }

    /**
     * What a post costs, or null when a purchase price or the cost per hour is not known.
     *
     * @param  list<Part>  $parts
     * @param  array<string, int|null>  $costs
     */
    private static function postCost(array $parts, int $minutes, array $costs, int $hourlyCostCents): ?int
    {
        if ($minutes > 0 && $hourlyCostCents === 0) {
            return null;
        }
        $cost = Money::mulDiv($minutes, $hourlyCostCents, 6000);
        foreach ($parts as $part) {
            if ($part['kind'] === 'kosten') {
                $cost += Money::mulDiv($part['quantity_hundredths'], $part['unit_price_cents'], 100);
            } elseif ($part['kind'] === 'artikel') {
                $purchase = $costs[mb_strtoupper((string) $part['code'])] ?? null;
                if ($purchase === null) {
                    return null;
                }
                $cost += Money::mulDiv($part['quantity_hundredths'], $purchase, 100);
            }
        }

        return $cost;
    }

    /**
     * The kilometres at the price per kilometre and the travel hours at the cost per hour.
     *
     * @param  array<string, int>|null  $travel
     */
    private static function travelCost(?array $travel, int $hourlyCostCents): int
    {
        $hours = ($travel['days'] ?? 0) * ($travel['installers'] ?? 0) * ($travel['minutes_hundredths'] ?? 0);

        return ($travel['km_cents'] ?? 0) + Money::mulDiv($hours, $hourlyCostCents, 6000);
    }
}
