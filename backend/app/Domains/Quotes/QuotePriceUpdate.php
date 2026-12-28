<?php

namespace App\Domains\Quotes;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Installation\ArticleFacts;
use App\Domains\Quotes\Installation\InstallationInput;
use App\Models\User;

/**
 * "Prijzen bijwerken" on a concept (Melding: TAK-0541): the article prices of the quote against today's prices for this
 * customer. A price that was typed stays, and so does the price of a packaging (`CODE@PACK`), which is not the price of the article.
 *
 * @phpstan-import-type Draft from QuoteBook
 * @phpstan-import-type Fact from ArticleFacts
 * @phpstan-import-type Part from InstallationInput
 */
final class QuotePriceUpdate
{
    public function __construct(private readonly QuoteBook $book, private readonly ArticleFacts $facts, private readonly AuditLog $audit) {}

    /**
     * How many article prices differ and what that does to the total, excluding VAT.
     *
     * @return array{changed: int, difference_cents: int}
     *
     * @throws QuoteRefused
     */
    public function difference(Quote $quote): array
    {
        if ($quote->status !== Quote::DRAFT) {
            return ['changed' => 0, 'difference_cents' => 0];
        }
        $before = $this->book->draftOf($quote);
        [$after, $changed] = $this->repriced($before);

        return ['changed' => $changed, 'difference_cents' => $changed === 0 ? 0 : $this->book->work($after, $quote)['quote']->excl_cents - $this->book->work($before, $quote)['quote']->excl_cents];
    }

    /**
     * Puts today's prices on the quote and answers how many changed.
     *
     * @throws QuoteRefused
     */
    public function apply(Quote $quote, User $actor): int
    {
        if ($quote->status !== Quote::DRAFT) {
            throw QuoteRefused::text('prices_concept_only');
        }
        [$draft, $changed] = $this->repriced($this->book->draftOf($quote));
        if ($changed > 0) {
            $this->book->update($quote, $draft, $this->book->draftVersion($quote));
            $this->audit->record('offerte_prijzen_bijgewerkt', $actor->id, ['quote' => $quote->id, 'number' => $quote->number, 'changes' => $changed]);
        }

        return $changed;
    }

    /**
     * @param  Draft  $draft
     * @return array{0: Draft, 1: int}
     */
    private function repriced(array $draft): array
    {
        $lines = $draft['lines'] ?? [];
        $unplaced = InstallationInput::parts($draft['installation']['unplaced'] ?? null);
        $posts = [];
        $ids = [];
        foreach ($lines as $index => $line) {
            if (is_array($line['post'] ?? null)) {
                $posts[$index] = InstallationInput::post($line['post']);
                array_push($ids, ...array_column($posts[$index]['parts'], 'article_id'));
            } else {
                $ids[] = $line['article_id'] ?? null;
            }
        }
        array_push($ids, ...array_column($unplaced, 'article_id'));
        $facts = $this->facts->of(array_values(array_filter($ids, is_string(...))), $draft['customer_id'] ?? null, ($draft['kind'] ?? null) === Quote::INSTALLATION);

        $changed = 0;
        foreach ($lines as $index => $line) {
            if (isset($posts[$index])) {
                $lines[$index]['post'] = [...$posts[$index], 'parts' => self::parts($posts[$index]['parts'], $facts, $changed)];

                continue;
            }
            $price = self::today($line['article_id'] ?? null, $line['code'] ?? null, $line['price_manual'] ?? true, $line['unit_price_cents'], $facts);
            if ($price !== null) {
                $lines[$index]['unit_price_cents'] = $price;
                $changed++;
            }
        }
        $draft['lines'] = $lines;
        if ($unplaced !== []) {
            $draft['installation'] = [...($draft['installation'] ?? []), 'unplaced' => self::parts($unplaced, $facts, $changed)];
        }

        return [$draft, $changed];
    }

    /**
     * @param  list<Part>  $parts
     * @param  array<string, Fact>  $facts
     * @return list<Part>
     */
    private static function parts(array $parts, array $facts, int &$changed): array
    {
        foreach ($parts as $index => $part) {
            $price = self::today($part['article_id'], $part['code'], $part['price_manual'], $part['unit_price_cents'], $facts);
            if ($price !== null) {
                $parts[$index]['unit_price_cents'] = $price;
                $changed++;
            }
        }

        return $parts;
    }

    /**
     * Today's price when it differs from the one on the quote, else null.
     *
     * @param  array<string, Fact>  $facts
     */
    private static function today(?string $articleId, ?string $code, bool $manual, int $current, array $facts): ?int
    {
        $price = $articleId === null || $manual || str_contains((string) $code, '@') ? null : ($facts[$articleId]['unit_price_cents'] ?? null);

        return $price === $current ? null : $price;
    }
}
