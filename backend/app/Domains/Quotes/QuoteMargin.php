<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Invoices\InvoiceMath;
use App\Support\Money;

/**
 * The margin of a quote in the editor (ADR 0112), internal only: per line and in total over the lines with a known
 * cost price (material with an article code and a purchase price, labour in hours at the cost per hour of the quote
 * settings); the rest is "no cost price" and does not count. Revenue is net, so after the discount: a line counts for
 * its share of the net total. Port of `QuoteCore.margin` of the old app, in whole cents and basis points; the same rule
 * for hours as the costing of a work order (WorkOrderCosting). Purchase prices never leave this class: the answer has
 * costs and margins, no prices per unit.
 *
 * @phpstan-type MarginLine array{section: string, code?: string|null, description: string, quantity_hundredths: int, unit?: string|null, unit_price_cents: int, optional?: bool, selected?: bool}
 * @phpstan-type LineMargin array{cost_cents: int, margin_cents: int, margin_bp: int|null, low: bool}|null
 * @phpstan-type Margin array{lines: list<array{counted: bool, margin: LineMargin}>, unknown: list<string>, revenue_cents: int, cost_cents: int, margin_cents: int, margin_bp: int|null, min_margin_bp: int, low: bool, known_lines: int}
 */
final class QuoteMargin
{
    public function __construct(private readonly ArticleDirectory $articles, private readonly QuoteSettings $settings) {}

    /**
     * The margin of the lines of a draft.
     *
     * @param  list<MarginLine>  $lines
     * @return Margin
     */
    public function of(array $lines, int $subtotalCents, int $exclCents): array
    {
        $codes = array_values(array_unique(array_filter(array_map(static fn (array $line): string => (string) ($line['code'] ?? ''), $lines))));
        $costs = [];
        foreach ($this->articles->byCodes($codes) as $code => $article) {
            $costs[$code] = $article['cost_price_cents'];
        }
        $settings = $this->settings->get();

        return self::calculate($lines, $subtotalCents, $exclCents, $costs, $settings['hourly_cost_cents'], $settings['min_margin_bp']);
    }

    /**
     * The calculation itself, without database.
     *
     * @param  list<MarginLine>  $lines
     * @param  array<string, int|null>  $costs  purchase price in cents per article code in capitals (null = unknown)
     * @return Margin
     */
    public static function calculate(array $lines, int $subtotalCents, int $exclCents, array $costs, int $hourlyCostCents, int $minMarginBp): array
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
            $amount = InvoiceMath::lineAmount($line['quantity_hundredths'], $line['unit_price_cents']);
            $code = mb_strtoupper(trim((string) ($line['code'] ?? '')));
            $purchase = $code !== '' ? ($costs[$code] ?? null) : null;
            $lineCost = null;
            if ($purchase !== null) {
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
        $bp = $revenue > 0 ? (int) round(($revenue - $cost) * Money::WHOLE_BP / $revenue) : null;

        return [
            'lines' => $result,
            'unknown' => $unknown,
            'revenue_cents' => $revenue,
            'cost_cents' => $cost,
            'margin_cents' => $revenue - $cost,
            'margin_bp' => $bp,
            'min_margin_bp' => $minMarginBp,
            'low' => $minMarginBp > 0 && $bp !== null && $bp < $minMarginBp,
            'known_lines' => $known,
        ];
    }
}
