<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\ShopPricer;

/**
 * An article that is phased out ("Uitlopend", Melding: TAK-0589, ADR 0187) is never bought again, so nobody can order or
 * quote more of it than there is: no backorder, for staff neither.
 *
 * @phpstan-type Short array{article_id: string, code: string, name: string, available: int}
 */
final class PhaseOutLimit
{
    public function __construct(private readonly ArticleDirectory $articles, private readonly StockDirectory $stock, private readonly Compositions $compositions) {}

    /**
     * The phased-out articles of which more is asked than is free, with what is free (never below zero).
     *
     * @param  array<string, int>  $wanted  article id => quantity in ten-thousandths of the base unit
     * @return list<Short> `available` in ten-thousandths
     */
    public function short(array $wanted): array
    {
        $wanted = $this->withParts($wanted);
        $ending = array_filter($this->articles->byIds(array_map(strval(...), array_keys($wanted))), static fn (array $article): bool => $article['phase_out']);
        $free = $ending === [] ? [] : $this->stock->free(array_keys($ending));
        $short = [];
        foreach ($ending as $id => $article) {
            $available = max(0, $free[$id] ?? 0);
            if ($wanted[$id] > $available) {
                $short[] = ['article_id' => $id, 'code' => $article['code'], 'name' => $article['name'], 'available' => $available];
            }
        }

        return $short;
    }

    /**
     * Adds what composed products ask of their parts: the pieces that are not assembled yet still have to be made.
     *
     * @param  array<string, int>  $wanted
     * @return array<string, int>
     */
    private function withParts(array $wanted): array
    {
        $parts = $this->compositions->stockPartsOf(array_map(strval(...), array_keys($wanted)));
        $assembled = $parts === [] ? [] : $this->stock->free(array_keys($parts));
        $all = $wanted;
        foreach ($parts as $id => $needed) {
            $make = max(0, $wanted[$id] - max(0, $assembled[$id] ?? 0));
            foreach ($make > 0 ? $needed : [] as $part) {
                $all[$part['article_id']] = ($all[$part['article_id']] ?? 0) + intdiv($make * $part['quantity'], Quantity::SCALE);
            }
        }

        return $all;
    }

    /**
     * Refuses an order for more than there is. Call it under OrderStock::lock() and before the order reserves, so two
     * orders at once never both get the last piece.
     *
     * @param  array<string, int>  $wanted  article id => ten-thousandths of the base unit
     * @param  array<string, int>  $mayWait  what the order waited for already: that may stay as it is
     *
     * @throws OrderRefused
     */
    public function guard(array $wanted, array $mayWait = []): void
    {
        $asked = $this->withParts($wanted);
        $mayWait = $mayWait === [] ? [] : $this->withParts($mayWait);
        $short = array_find($this->short($wanted), static fn (array $line): bool => $asked[$line['article_id']] > ($mayWait[$line['article_id']] ?? 0));
        if ($short !== null) {
            throw new OrderRefused(409, 'phase_out_short', ['article' => $short['code'], 'available' => Quantity::format($short['available'])], self::message($short));
        }
    }

    /**
     * The same for the lines of a quote: an article or only its code, with the packaging in the code (`CODE@PACK`).
     *
     * @param  list<array{article_id: string|null, code: string|null, quantity_hundredths: int}>  $lines
     * @return list<Short>
     */
    public function shortOnLines(array $lines): array
    {
        $byCode = $this->articles->byCodes(array_values(array_filter(array_map(static fn (array $line): string => $line['article_id'] === null ? ShopPricer::split(trim((string) $line['code']))[0] : '', $lines), static fn (string $code): bool => $code !== '')));
        $factors = $this->articles->packagingFactors([...array_values(array_filter(array_column($lines, 'article_id'), is_string(...))), ...array_column($byCode, 'id')]);
        $wanted = [];
        foreach ($lines as $line) {
            [$code, $pack] = ShopPricer::split(trim((string) $line['code']));
            $id = $line['article_id'] ?? $byCode[mb_strtoupper($code)]['id'] ?? null;
            if ($id !== null && $line['quantity_hundredths'] > 0) {
                $wanted[$id] = ($wanted[$id] ?? 0) + $line['quantity_hundredths'] * ($factors[$id][mb_strtoupper(trim($pack))] ?? 1) * intdiv(Quantity::SCALE, 100);
            }
        }

        return $this->short($wanted);
    }

    /**
     * What the lines of an order ask per article, in ten-thousandths.
     *
     * @param  list<array{article_id: string, qty: int}>  $lines  in whole base units
     * @return array<string, int>
     */
    public static function perArticle(array $lines): array
    {
        $wanted = [];
        foreach ($lines as $line) {
            $wanted[$line['article_id']] = ($wanted[$line['article_id']] ?? 0) + $line['qty'] * Quantity::SCALE;
        }

        return $wanted;
    }

    /**
     * The message for whoever asks too much.
     *
     * @param  Short  $short
     */
    public static function message(array $short): string
    {
        return StockText::get($short['available'] > 0 ? 'phase_out_short' : 'phase_out_gone', [
            'article' => $short['code'].' '.$short['name'], 'available' => str_replace('.', ',', Quantity::format($short['available'])),
        ]);
    }
}
