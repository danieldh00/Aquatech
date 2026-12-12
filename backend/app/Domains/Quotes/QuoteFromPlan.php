<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanKernel;
use App\Domains\Planner\PlannerData;

/**
 * Quote lines from a stored irrigation plan (ADR 0070), the same as QuoteCore.fromPlan in the old app: the planner core
 * (PlanKernel) gives the bill of materials, the labour hours by the fixed norms and the call-out fee; the money comes
 * from here in cents: an article of the own list keeps its sale price and VAT, labour gets the hourly rate and the
 * call-out fee comes from the quote settings. Used by the button "Offerte maken" in the planner and by the AI tool
 * plan_omzetten.
 *
 * @phpstan-import-type DraftLine from QuoteBook
 *
 * @phpstan-type PlanLines array{lines: list<DraftLine>, summary: array<string, mixed>, warnings: list<string>}
 */
final class QuoteFromPlan
{
    /** At most this many lines from one plan (QuoteBook allows more, but a plan never needs them). */
    public const int MAX_LINES = 200;

    public function __construct(
        private readonly PlanKernel $kernel,
        private readonly PlannerData $data,
        private readonly QuoteSettings $settings,
        private readonly ArticleDirectory $articles,
    ) {}

    /**
     * The lines of the plan, or `['problems' => [...]]` with sentences for the user when the core could not run.
     *
     * @return PlanLines|array{problems: list<string>}
     */
    public function lines(Plan $plan): array
    {
        $settings = $this->settings->get();
        $vat = in_array($settings['vat_rate'], [21, 9, 0], true) ? $settings['vat_rate'] : 21;
        $answer = $this->kernel->quoteLines($plan->data, $this->data, [
            'hourlyRate' => $settings['hourly_rate_cents'] / 100,
            'markupPct' => $settings['markup_bp'] / 100,
            'vatRate' => $vat,
            'callOutFee' => $settings['call_out_cents'] / 100,
        ]);
        if (isset($answer['problems']) && is_array($answer['problems'])) {
            return ['problems' => array_values(array_map(static fn (mixed $problem): string => is_string($problem) ? $problem : '', $answer['problems']))];
        }
        $raw = is_array($answer['lines'] ?? null) ? array_slice(array_values($answer['lines']), 0, self::MAX_LINES) : [];
        $codes = [];
        foreach ($raw as $line) {
            if (is_array($line) && ($line['section'] ?? null) === 'materiaal' && is_string($line['code'] ?? null) && $line['code'] !== '') {
                $codes[] = $line['code'];
            }
        }
        $byCode = [];
        foreach ($codes === [] ? [] : $this->articles->orderable(codes: array_values(array_unique($codes))) as $article) {
            $byCode[$article['code']] = $article;
        }

        $lines = [];
        foreach ($raw as $line) {
            if (! is_array($line)) {
                continue;
            }
            $section = in_array($line['section'] ?? null, ['materiaal', 'arbeid', 'overig'], true) ? $line['section'] : 'overig';
            $quantity = is_numeric($line['qty'] ?? null) ? (float) $line['qty'] : 0.0;
            $description = mb_substr(trim(is_string($line['description'] ?? null) ? $line['description'] : ''), 0, 500);
            if ($quantity <= 0 || $description === '') {
                continue;
            }
            $code = is_string($line['code'] ?? null) ? mb_substr($line['code'], 0, 40) : '';
            $article = $section === 'materiaal' ? ($byCode[$code] ?? null) : null;
            $price = match (true) {
                $article !== null => $article['sale_price_cents'],
                $section === 'arbeid' => $settings['hourly_rate_cents'],
                $section === 'overig' => $settings['call_out_cents'],
                // A code of the standard catalogue without an own article: the indicative price of the planner.
                default => (int) round((is_numeric($line['price'] ?? null) ? (float) $line['price'] : 0.0) * 100),
            };
            $lines[] = [
                'section' => $section, 'article_id' => $article['id'] ?? null, 'code' => $code === '' ? null : $code,
                'description' => $description, 'quantity_hundredths' => (int) round($quantity * 100),
                'unit' => mb_substr(is_string($line['unit'] ?? null) ? $line['unit'] : '', 0, 20),
                'unit_price_cents' => $price, 'vat_rate' => $article !== null ? (int) $article['vat_rate'] : $vat,
            ];
        }
        $warnings = [];
        foreach (is_array($answer['warnings'] ?? null) ? $answer['warnings'] : [] as $warning) {
            if (is_string($warning) && $warning !== '') {
                $warnings[] = mb_substr($warning, 0, 500);
            }
        }
        /** @var array<string, mixed> $summary */
        $summary = is_array($answer['summary'] ?? null) ? $answer['summary'] : [];

        return ['lines' => $lines, 'summary' => $summary, 'warnings' => $warnings];
    }
}
