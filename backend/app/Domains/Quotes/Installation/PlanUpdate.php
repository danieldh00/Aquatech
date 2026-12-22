<?php

namespace App\Domains\Quotes\Installation;

use App\Domains\Planner\Plan;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteBook;
use App\Domains\Quotes\QuoteFromPlan;
use App\Domains\Quotes\QuoteRefused;

/**
 * "Bijwerken uit plan" on a quote (ADR 0172, Melding: TAK-0366): compares the plan with what it asked at the last take-over
 * and moves only that difference to the quote. More or new material goes to "Nog in te delen"; less comes off there first
 * and then off the posts. Posts, typed amounts, own parts and the grouping stay. A sent quote goes back to concept, so the
 * customer only gets the change after it is sent again.
 *
 * @phpstan-import-type Part from InstallationInput
 *
 * @phpstan-type PlanChange array{plan_key: string, description: string, unit: string|null, before_hundredths: int, after_hundredths: int}
 */
final class PlanUpdate
{
    public function __construct(private readonly QuoteFromPlan $fromPlan, private readonly QuoteBook $book) {}

    /**
     * What changed in the plan since the last take-over.
     *
     * @return list<PlanChange>
     *
     * @throws QuoteRefused
     */
    public function changes(Quote $quote, Plan $plan): array
    {
        return self::compare(self::block($quote), $this->parts($quote, $plan), self::partsOf($quote));
    }

    /**
     * Takes the changes over and answers how many there were.
     *
     * @throws QuoteRefused
     */
    public function apply(Quote $quote, Plan $plan): int
    {
        $current = $this->parts($quote, $plan);
        $changes = self::compare(self::block($quote), $current, self::partsOf($quote));
        if ($changes === []) {
            return 0;
        }
        $byKey = array_column($current, null, 'plan_key');
        $draft = $this->book->draftOf($quote);
        $unplaced = self::block($quote)['unplaced'];
        $posts = [];
        foreach ($draft['lines'] ?? [] as $index => $line) {
            if (is_array($line['post'] ?? null)) {
                $posts[$index] = InstallationInput::post($line['post']);
            }
        }
        foreach ($changes as $change) {
            $delta = $change['after_hundredths'] - $change['before_hundredths'];
            if ($delta > 0) {
                $unplaced = self::add($unplaced, $byKey[$change['plan_key']], $delta);

                continue;
            }
            [$unplaced, $left] = self::take($unplaced, $change['plan_key'], -$delta);
            foreach (array_reverse(array_keys($posts)) as $index) {
                [$parts, $left] = self::take($posts[$index]['parts'], $change['plan_key'], $left);
                $posts[$index]['parts'] = $parts;
            }
        }
        $lines = [];
        foreach ($draft['lines'] ?? [] as $index => $line) {
            $lines[] = isset($posts[$index]) ? [...$line, 'post' => $posts[$index]] : $line;
        }
        $draft['lines'] = $lines;
        $draft['installation'] = [...($draft['installation'] ?? []), 'unplaced' => $unplaced, 'plan' => QuoteFromPlan::quantities($current)];
        $this->book->update($quote, $draft);

        return count($changes);
    }

    /**
     * @param  array{plan: array<string, int>, ...}  $block
     * @param  list<Part>  $current
     * @param  list<Part>  $known  the parts on the quote, for the name of something that left the plan
     * @return list<PlanChange>
     */
    private static function compare(array $block, array $current, array $known): array
    {
        $before = $block['plan'];
        $after = QuoteFromPlan::quantities($current);
        $names = [...array_column($known, null, 'plan_key'), ...array_column($current, null, 'plan_key')];
        $changes = [];
        foreach (array_keys([...$before, ...$after]) as $key) {
            if (($before[$key] ?? 0) !== ($after[$key] ?? 0)) {
                $changes[] = [
                    'plan_key' => $key, 'description' => $names[$key]['description'] ?? (string) preg_replace('/^[a-z]+:/', '', $key), 'unit' => $names[$key]['unit'] ?? null,
                    'before_hundredths' => $before[$key] ?? 0, 'after_hundredths' => $after[$key] ?? 0,
                ];
            }
        }

        return $changes;
    }

    /**
     * @return list<Part>
     *
     * @throws QuoteRefused
     */
    private function parts(Quote $quote, Plan $plan): array
    {
        $converted = $this->fromPlan->parts($plan, $quote->customer_id);
        if (isset($converted['problems'])) {
            throw new QuoteRefused('Dit plan kan niet omgezet worden: '.implode(' ', $converted['problems']), 422, 'plan_unusable');
        }

        return $converted['parts'];
    }

    /**
     * @return array{plan: array<string, int>, unplaced: list<Part>, ...}
     */
    private static function block(Quote $quote): array
    {
        return InstallationInput::block($quote->installation ?? []);
    }

    /**
     * @return list<Part>
     */
    private static function partsOf(Quote $quote): array
    {
        $parts = self::block($quote)['unplaced'];
        foreach ($quote->lines as $line) {
            array_push($parts, ...InstallationInput::parts($line->installation['post']['parts'] ?? null));
        }

        return $parts;
    }

    /**
     * @param  list<Part>  $parts
     * @param  Part  $part
     * @return list<Part>
     */
    private static function add(array $parts, array $part, int $quantity): array
    {
        foreach ($parts as $index => $existing) {
            if ($existing['plan_key'] === $part['plan_key']) {
                $parts[$index]['quantity_hundredths'] += $quantity;

                return $parts;
            }
        }

        return [...$parts, [...$part, 'quantity_hundredths' => $quantity]];
    }

    /**
     * Takes a quantity off the parts of a plan key; a part that reaches zero goes.
     *
     * @param  list<Part>  $parts
     * @return array{0: list<Part>, 1: int} the parts and what could not be taken off
     */
    private static function take(array $parts, string $planKey, int $quantity): array
    {
        $rest = [];
        foreach ($parts as $part) {
            if ($part['plan_key'] === $planKey && $quantity > 0) {
                $taken = min($quantity, $part['quantity_hundredths']);
                $quantity -= $taken;
                $part['quantity_hundredths'] -= $taken;
                if ($part['quantity_hundredths'] === 0) {
                    continue;
                }
            }
            $rest[] = $part;
        }

        return [$rest, $quantity];
    }
}
