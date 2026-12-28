<?php

namespace App\Domains\Quotes;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Planner\Plan;
use App\Domains\Planner\PlanKernel;
use App\Domains\Planner\PlannerData;
use App\Domains\Quotes\Installation\ArticleFacts;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Support\Money;
use Illuminate\Support\Str;

/**
 * Quote lines from a stored irrigation plan (ADR 0070), the same as QuoteCore.fromPlan in the old app: the planner core
 * (PlanKernel) gives the bill of materials, the labour hours by the fixed norms and the call-out fee; the money comes
 * from here in cents: an article of the own list keeps its sale price and VAT, labour gets the hourly rate and the
 * call-out fee comes from the quote settings (lines(), for a work order from a plan). A quote gets the same as parts that
 * still have to be placed under a post (parts(), ADR 0172), used by the button "Offerte maken" in the planner and by the
 * AI tool plan_omzetten.
 *
 * @phpstan-import-type DraftLine from QuoteBook
 * @phpstan-import-type Part from InstallationInput
 * @phpstan-import-type OrderableArticle from ArticleDirectory
 *
 * @phpstan-type PlanLines array{lines: list<DraftLine>, summary: array<string, mixed>, warnings: list<string>}
 * @phpstan-type PlanParts array{parts: list<Part>, summary: array<string, mixed>, warnings: list<string>}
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
        private readonly ArticleFacts $facts,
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
        $answer = $this->answer($plan);
        if (isset($answer['problems'])) {
            return ['problems' => self::problems($answer['problems'])];
        }
        $raw = is_array($answer['lines'] ?? null) ? array_slice(array_values($answer['lines']), 0, self::MAX_LINES) : [];
        $articles = $this->articlesOf(array_values(array_filter($raw, static fn (mixed $line): bool => is_array($line) && ($line['section'] ?? null) === 'materiaal')));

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
            $article = $section === 'materiaal' ? ($articles[$code] ?? null) : null;
            $price = match (true) {
                $article !== null => $article['sale_price_cents'],
                $section === 'arbeid' => $settings['hourly_rate_cents'],
                $section === 'overig' => $settings['call_out_cents'],
                // A code of the standard catalogue without an own article: the indicative price of the planner.
                default => (int) round((is_numeric($line['price'] ?? null) ? (float) $line['price'] : 0.0) * 100),
            };
            $lines[] = [
                'section' => $section, 'article_id' => $article['id'] ?? null, 'code' => $article['code'] ?? ($code === '' ? null : $code),
                'description' => $description, 'quantity_hundredths' => (int) round($quantity * 100),
                'unit' => mb_substr(is_string($line['unit'] ?? null) ? $line['unit'] : '', 0, 20),
                'unit_price_cents' => $price, 'vat_rate' => $article !== null ? (int) $article['vat_rate'] : $vat,
            ];
        }

        return ['lines' => $lines, 'summary' => self::summary($answer), 'warnings' => self::warnings($answer)];
    }

    /**
     * The plan as parts for "Nog in te delen": the material at the price of the customer, the parts without an own article
     * (not linked) and the work that belongs to no article. Work that has its time on every article (Melding: TAK-0362) is left
     * out; with a time on some, that time comes off, so hours never count twice; the call-out fee is replaced by the travel costs of the quote.
     *
     * @return PlanParts|array{problems: list<string>}
     */
    public function parts(Plan $plan, ?string $customerId): array
    {
        $answer = $this->answer($plan);
        if (isset($answer['problems'])) {
            return ['problems' => self::problems($answer['problems'])];
        }
        $rows = [
            ...(is_array($answer['lines'] ?? null) ? array_values($answer['lines']) : []),
            ...array_map(static fn (mixed $row): array => [...(is_array($row) ? $row : []), 'section' => 'missing'], is_array($answer['missing'] ?? null) ? array_values($answer['missing']) : []),
        ];
        $amounts = [];
        foreach ($rows as $row) {
            if (is_array($row) && is_string($row['code'] ?? null) && $row['code'] !== '') {
                $amounts[$row['code']] = ($amounts[$row['code']] ?? 0) + (is_numeric($row['qty'] ?? null) ? (int) round((float) $row['qty'] * 100) : 0);
            }
        }
        // Keyed by the code as the plan writes it; the article itself may have another code by now.
        $ids = array_map(static fn (array $article): string => $article['id'], $this->articlesOf($rows));
        $facts = $this->facts->of(array_values($ids), $customerId, true);

        $parts = [];
        $partly = [];
        foreach (array_slice($rows, 0, InstallationInput::MAX_PARTS) as $row) {
            $quantity = is_array($row) && is_numeric($row['qty'] ?? null) ? (int) round((float) $row['qty'] * 100) : 0;
            if (! is_array($row) || $quantity <= 0 || ($row['section'] ?? null) === 'overig') {
                continue;
            }
            $code = is_string($row['code'] ?? null) ? mb_substr($row['code'], 0, 40) : '';
            if (($row['section'] ?? null) === 'arbeid') {
                $covers = array_unique(array_filter(is_array($row['covers'] ?? null) ? $row['covers'] : [], is_string(...)));
                $timed = array_filter($covers, static fn (string $cover): bool => ($facts[$ids[$cover] ?? '']['minutes_hundredths'] ?? null) !== null);
                if ($timed !== []) {
                    // Only some articles have a time: the row keeps what those do not count already.
                    $minutes = array_sum(array_map(static fn (string $cover): int => Money::mulDiv($amounts[$cover] ?? 0, $facts[$ids[$cover]]['minutes_hundredths'] ?? 0, 100), $timed));
                    $quantity = count($timed) === count($covers) ? 0 : max(0, $quantity - intdiv($minutes + 30, 60));
                    if (count($timed) < count($covers)) {
                        $partly[] = (is_string($row['description'] ?? null) ? $row['description'] : 'Arbeid').': '.number_format($quantity / 100, 2, ',', '.').' uur';
                    }
                }
                if ($quantity > 0) {
                    // Hours as quantity: 60 minutes per unit.
                    $parts[] = InstallationInput::part([
                        'kind' => 'arbeid', 'description' => $row['description'] ?? '', 'quantity_hundredths' => $quantity, 'unit' => 'uur', 'minutes_hundredths' => 6000,
                        'plan_key' => 'werk:'.(is_string($row['norm'] ?? null) ? $row['norm'] : ''),
                    ]);
                }

                continue;
            }
            $fact = $facts[$ids[$code] ?? ''] ?? null;
            $parts[] = InstallationInput::part([
                'kind' => 'artikel', 'article_id' => $fact['id'] ?? null, 'code' => $fact['code'] ?? $code, 'description' => $fact['name'] ?? $row['description'] ?? '', 'quantity_hundredths' => $quantity,
                'unit' => $fact['unit'] ?? $row['unit'] ?? null, 'plan_key' => 'artikel:'.$code,
                // A code of the standard catalogue without an own article: the indicative price of the planner.
                'unit_price_cents' => $fact['unit_price_cents'] ?? (int) round((is_numeric($row['price'] ?? null) ? (float) $row['price'] : 0.0) * 100),
            ]);
        }
        // Parts without an own article are in the list itself, so the sentence about them is not needed.
        $warnings = array_values(array_filter(self::warnings($answer), static fn (string $warning): bool => ! str_starts_with($warning, 'Niet in het eigen assortiment')));

        if ($partly !== []) {
            $warnings[] = 'Niet elk artikel bij dit werk heeft een installatietijd. Controleer de uren die overblijven voor de andere artikelen: '.implode('; ', $partly).'.';
        }

        return ['parts' => $parts, 'summary' => self::summary($answer), 'warnings' => $warnings];
    }

    /**
     * The quantities of the plan per plan key, for the next "Bijwerken uit plan".
     *
     * @param  list<Part>  $parts
     * @return array<string, int>
     */
    public static function quantities(array $parts): array
    {
        $quantities = [];
        foreach ($parts as $part) {
            if ($part['plan_key'] !== null) {
                $quantities[$part['plan_key']] = ($quantities[$part['plan_key']] ?? 0) + $part['quantity_hundredths'];
            }
        }

        return $quantities;
    }

    /**
     * The own articles of the rows, by the code in the plan: by the id the core gives, and by code for a row without one.
     *
     * @param  list<mixed>  $rows
     * @return array<string, OrderableArticle>
     */
    private function articlesOf(array $rows): array
    {
        $ids = [];
        $codes = [];
        foreach ($rows as $row) {
            $code = is_array($row) ? ($row['code'] ?? null) : null;
            if (! is_string($code) || $code === '') {
                continue;
            }
            $id = $row['articleId'] ?? null;
            if (is_string($id) && Str::isUuid($id)) {
                $ids[$code] = $id;
            } else {
                $codes[] = $code;
            }
        }
        $byId = array_column($this->articles->orderable(ids: array_values(array_unique($ids))), null, 'id');
        $byCode = [];
        foreach ($this->articles->orderable(codes: array_values(array_unique($codes))) as $article) {
            $byCode[mb_strtoupper($article['code'])] = $article;
        }
        $found = array_map(static fn (string $id): ?array => $byId[$id] ?? null, $ids);
        foreach ($codes as $code) {
            $found[$code] ??= $byCode[mb_strtoupper($code)] ?? null;
        }

        return array_filter($found, static fn (?array $article): bool => $article !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(Plan $plan): array
    {
        $settings = $this->settings->get();

        return $this->kernel->quoteLines($plan->data, $this->data, [
            'hourlyRate' => $settings['hourly_rate_cents'] / 100,
            'markupPct' => $settings['markup_bp'] / 100,
            'vatRate' => in_array($settings['vat_rate'], [21, 9, 0], true) ? $settings['vat_rate'] : 21,
            'callOutFee' => $settings['call_out_cents'] / 100,
        ]);
    }

    /**
     * @return list<string>
     */
    private static function problems(mixed $problems): array
    {
        return array_values(array_map(static fn (mixed $problem): string => is_string($problem) ? $problem : '', is_array($problems) ? $problems : []));
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return list<string>
     */
    private static function warnings(array $answer): array
    {
        $warnings = [];
        foreach (is_array($answer['warnings'] ?? null) ? $answer['warnings'] : [] as $warning) {
            if (is_string($warning) && $warning !== '') {
                $warnings[] = mb_substr($warning, 0, 500);
            }
        }

        return $warnings;
    }

    /**
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private static function summary(array $answer): array
    {
        /** @var array<string, mixed> $summary */
        $summary = is_array($answer['summary'] ?? null) ? $answer['summary'] : [];

        return $summary;
    }
}
