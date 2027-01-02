<?php

namespace App\Domains\Stock;

use App\Domains\Articles\ArticleDirectory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Stock count via Excel (ADR 0030, as in the old application): the page Import/export reads the file in the browser
 * and sends the cells as text. First a check per article (nothing written), then booking a `telling` movement per
 * changed article. The same article code more than once = more FIFO layers. An error in one line of an article stops
 * that whole article. Empty "Geteld aantal" = skip; an empty price never clears anything.
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 *
 * @phpstan-type ImportRow array{code: string, counted: string, expected?: string, cost_price: string, date: string, note: string}
 * @phpstan-type PlanLine array{quantity: int|null, unit_cost_cents: int|null, date: string}
 * @phpstan-type Result array{line: int, code: string, name: string, status: string, problems: list<string>, warnings: list<string>, changes: list<array{label: string, from: string, to: string}>, value_difference_cents: int|null, article: ArticleBrief|null, lines: list<PlanLine>, note: string, expected: int|null, on_hand: int, off_shelf: array{quantity: int, text: string}|null}
 */
final class CountImport
{
    public const int MAX_ROWS = 5000;

    public const string CHANGES = 'wijzigt';

    public const string UNCHANGED = 'ongewijzigd';

    public const string SKIPPED = 'overgeslagen';

    public const string ERROR = 'fout';

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly StockLedger $ledger,
        private readonly CostLayers $layers,
        private readonly ShelfGoods $shelfGoods,
    ) {}

    /**
     * Checks the rows against the stock. Writes nothing.
     *
     * @param  list<ImportRow>  $rows  in file order; line numbers start at 2 (row 1 is the heading)
     * @return list<Result>
     */
    public function plan(array $rows, bool $showPrices = true): array
    {
        $found = $this->articles->byCodes(array_values(array_filter(array_map(static fn (array $row): string => trim($row['code']), $rows), static fn (string $code): bool => $code !== '')));
        /** @var array<string, Result> $groups */
        $groups = [];
        foreach ($rows as $index => $row) {
            $line = $index + 2;
            $code = mb_strtoupper(trim($row['code']));
            if ($code === '') {
                continue;
            }
            // Group on the article, not on the typed code: a code and an old number of the same article are one article.
            $key = isset($found[$code]) ? 'article:'.$found[$code]['id'] : 'code:'.$code;
            $groups[$key] ??= ['line' => $line, 'code' => $code, 'name' => '', 'status' => self::SKIPPED, 'problems' => [], 'warnings' => [], 'changes' => [], 'value_difference_cents' => null, 'article' => $found[$code] ?? null, 'lines' => [], 'note' => '', 'expected' => null, 'on_hand' => 0, 'off_shelf' => null];
            $group = &$groups[$key];
            $quantity = null;
            $counted = trim($row['counted']);
            if ($counted !== '') {
                $quantity = self::quantity($counted);
                if ($quantity === null) {
                    $group['problems'][] = StockText::get('import_quantity', ['line' => $line, 'value' => $counted]);
                } elseif ($quantity < 0) {
                    $group['problems'][] = StockText::get('import_negative', ['line' => $line]);
                }
            }
            $cost = null;
            $costText = trim($row['cost_price']);
            if ($costText !== '') {
                $cost = self::cents($costText);
                if ($cost === null) {
                    $group['problems'][] = StockText::get('import_cost', ['line' => $line, 'value' => $costText]);
                } elseif (preg_match('/^[€\s]*\d{1,3}\.\d{3}\s*$/u', $costText) === 1) {
                    // "1.234" is read as 1,234 (decimal point); in Dutch it may mean 1234.
                    $group['warnings'][] = StockText::get('import_cost_point', ['line' => $line, 'value' => $costText]);
                }
            }
            $dateText = trim($row['date']);
            $date = $dateText === '' ? '' : (self::date($dateText) ?? false);
            if ($date === false) {
                $group['problems'][] = StockText::get('import_date', ['line' => $line, 'value' => $dateText]);
                $date = '';
            }
            $group['lines'][] = ['quantity' => $quantity, 'unit_cost_cents' => $cost, 'date' => $date];
            if ($group['note'] === '' && trim($row['note']) !== '') {
                $group['note'] = mb_substr(trim($row['note']), 0, 200);
            }
            $group['expected'] ??= self::quantity(trim($row['expected'] ?? ''));
            unset($group);
        }

        $levels = $this->ledger->levels(array_values(array_filter(array_map(static fn (array $group): ?string => $group['article']['id'] ?? null, $groups))));

        $counts = [];
        foreach ($groups as &$group) {
            $articleId = $group['article']['id'] ?? null;
            if ($articleId === null) {
                continue;
            }
            $group['on_hand'] = isset($levels[$articleId]) ? Quantity::parse($levels[$articleId]['on_hand']) : 0;
            $counted = self::counted($group['lines']);
            if ($counted !== []) {
                $counts[$articleId] = ['counted' => self::totalOf($counted), 'on_hand' => $group['on_hand']];
            }
        }
        unset($group);
        $offShelf = $this->shelfGoods->counting($counts);

        return array_values(array_map(fn (array $group): array => $this->judge([...$group, 'off_shelf' => $offShelf[$group['article']['id'] ?? ''] ?? null], $showPrices), $groups));
    }

    /**
     * Books every article with status "wijzigt", one transaction per article. Returns how many were booked and which failed.
     *
     * @param  list<Result>  $results
     * @return array{updated: int, failed: list<array{line: int, code: string, message: string}>}
     */
    public function apply(array $results, User $actor): array
    {
        $updated = 0;
        $failed = [];
        $stamp = CarbonImmutable::now('Europe/Amsterdam')->format('d-m-Y');
        foreach ($results as $result) {
            if ($result['status'] !== self::CHANGES || $result['article'] === null) {
                continue;
            }
            $note = 'Telling via Excel '.$stamp.($result['note'] !== '' ? ': '.$result['note'] : '');
            try {
                DB::transaction(fn () => $this->book($result['article'], $result, $note, $actor));
                $updated++;
            } catch (StockException $error) {
                $failed[] = ['line' => $result['line'], 'code' => $result['code'], 'message' => $error->getMessage()];
            }
        }

        return ['updated' => $updated, 'failed' => $failed];
    }

    /**
     * One line: the stock becomes the counted quantity (more = new layer, less = FIFO off). More lines: the file gives
     * the complete build-up and replaces the layers. No quantity: only the purchase price. The purchase price of the
     * article becomes that of the last line with a price. Goods that are off the shelf but not booked off yet are added
     * (ADR 0180).
     *
     * @param  ArticleBrief  $article
     * @param  Result  $result
     */
    private function book(array $article, array $result, string $note, User $actor): void
    {
        $lines = $result['lines'];
        $counted = self::counted($lines);
        if ($counted !== []) {
            $total = self::totalOf($counted);
            $before = Quantity::parse($this->ledger->lockedLevel($article['id'])->on_hand);
            // Booked since the check (a nacalculatie, a shipment): look again at what is off the shelf.
            $offShelf = $before === $result['on_hand'] ? $result['off_shelf']
                : ($this->shelfGoods->counting([$article['id'] => ['counted' => $total, 'on_hand' => $before]])[$article['id']] ?? null);
            $offShelfQuantity = $offShelf['quantity'] ?? 0;
            if ($offShelf !== null) {
                $note .= ' — '.StockText::get('off_shelf_note', ['counted' => Quantity::format($total), 'goods' => $offShelf['text']]);
            }
            $delta = $total + $offShelfQuantity - $before;
            $single = count($counted) === 1;
            if (! $single || $delta !== 0) {
                $unitCost = $single && $counted[0]['unit_cost_cents'] !== null ? $counted[0]['unit_cost_cents'] : false;
                $movementId = $this->ledger->bookFor($article, $delta, StockMovement::COUNT, 'telling-excel', $note, $actor, $unitCost);
                if (! $single) {
                    $layers = [];
                    $previous = '';
                    // The price of the layers as they are now, before the file replaces them.
                    $average = $this->layers->averages([$article['id']])[$article['id']] ?? $article['cost_price_cents'];
                    foreach ($counted as $line) {
                        $previous = $line['date'] !== '' ? $line['date'] : $previous;
                        $layers[] = [
                            'quantity' => (int) $line['quantity'],
                            'unit_cost_cents' => $line['unit_cost_cents'] ?? $article['cost_price_cents'],
                            'date' => $previous,
                        ];
                    }
                    usort($layers, static fn (array $left, array $right): int => strcmp($left['date'], $right['date']));
                    $now = CarbonImmutable::now();
                    $layers = array_map(static fn (array $layer): array => [
                        'quantity' => $layer['quantity'],
                        'unit_cost_cents' => $layer['unit_cost_cents'],
                        'received_at' => $layer['date'] === '' ? $now : CarbonImmutable::parse($layer['date'].' 12:00:00', 'UTC'),
                    ], $layers);
                    if ($offShelfQuantity > 0) {
                        // Goods off the shelf get a layer in front: they are booked off first and the layers of the file stay.
                        $layers = [['quantity' => $offShelfQuantity, 'unit_cost_cents' => $average, 'received_at' => min($now, ...array_column($layers, 'received_at'))], ...$layers];
                    }
                    $this->layers->replace($article['id'], $movementId, $layers);
                }
            }
        }
        $priced = array_values(array_filter($lines, static fn (array $line): bool => $line['unit_cost_cents'] !== null));
        if ($priced !== []) {
            $this->articles->setCostPrice($article['id'], (int) $priced[count($priced) - 1]['unit_cost_cents'], $actor->id, 'telling');
        }
    }

    /**
     * @param  Result  $group
     * @return Result
     */
    private function judge(array $group, bool $showPrices): array
    {
        $article = $group['article'];
        if ($article === null) {
            return [...$group, 'status' => self::ERROR, 'problems' => [StockText::get('import_unknown', ['code' => $group['code']]), ...$group['problems']]];
        }
        $group['name'] = $article['name'];
        if (! $article['bookable']) {
            return [...$group, 'status' => self::ERROR, 'problems' => [StockText::get('import_archived'), ...$group['problems']]];
        }
        if ($article['is_group']) {
            return [...$group, 'status' => self::ERROR, 'problems' => [StockText::get('import_group'), ...$group['problems']]];
        }
        if ($group['problems'] !== []) {
            return [...$group, 'status' => self::ERROR];
        }
        $counted = self::counted($group['lines']);
        $priced = array_values(array_filter($group['lines'], static fn (array $line): bool => $line['unit_cost_cents'] !== null));
        if ($counted === [] && $priced === []) {
            return [...$group, 'status' => self::SKIPPED, 'warnings' => [StockText::get('import_not_counted')]];
        }
        $lastCost = $priced === [] ? null : $priced[count($priced) - 1]['unit_cost_cents'];
        $costChanges = $lastCost !== null && $lastCost !== $article['cost_price_cents'];
        $changed = $costChanges;
        $changes = [];
        $valueDifference = null;
        if ($counted !== []) {
            $onHand = $group['on_hand'];
            $offShelf = $group['off_shelf']['quantity'] ?? 0;
            $total = self::totalOf($counted) + $offShelf;
            $difference = $total - $onHand;
            $valueDifference = self::valueDifference($article['cost_price_cents'], $onHand, $offShelf === 0 ? $counted : [...$counted, ['quantity' => $offShelf, 'unit_cost_cents' => null, 'date' => '']]);
            if ($group['off_shelf'] !== null) {
                $group['warnings'][] = StockText::get('off_shelf_added', ['goods' => $group['off_shelf']['text']]);
                if ($difference > 0) {
                    $group['warnings'][] = StockText::get('off_shelf_above');
                }
            }
            if (count($counted) > 1) {
                $changed = true;
                foreach ($counted as $index => $line) {
                    $changes[] = ['label' => 'Laag '.($index + 1), 'from' => '', 'to' => Quantity::format((int) $line['quantity']).($showPrices ? ' × '.self::euro($line['unit_cost_cents'] ?? $article['cost_price_cents']) : '').($line['date'] !== '' ? ' ('.$line['date'].')' : '')];
                }
            } else {
                if ($counted[0]['date'] !== '') {
                    $group['warnings'][] = StockText::get('import_date_single');
                }
                $changed = $changed || $difference !== 0;
            }
            if ($group['expected'] !== null && $group['expected'] !== $onHand && ($difference !== 0 || count($counted) > 1)) {
                // Booked since the list was made: a count from before that booking would undo it (Melding: TAK-0522).
                $group['warnings'][] = StockText::get('import_stock_moved', ['then' => Quantity::format($group['expected']), 'now' => Quantity::format($onHand)]);
            }
            array_unshift($changes, ['label' => 'Voorraad', 'from' => Quantity::format($onHand), 'to' => Quantity::format($total).' (verschil '.($difference > 0 ? '+' : '').Quantity::format($difference).')']);
        } else {
            $changes[] = ['label' => 'Alleen inkoopprijs', 'from' => '', 'to' => 'geen voorraadmutatie'];
        }
        if ($costChanges) {
            $changes[] = ['label' => 'Inkoopprijs', 'from' => self::euro($article['cost_price_cents']), 'to' => self::euro($lastCost)];
        }

        return [...$group, 'status' => $changed ? self::CHANGES : self::UNCHANGED, 'changes' => $changed ? $changes : [], 'value_difference_cents' => $changed ? $valueDifference : null];
    }

    /**
     * The lines with a counted quantity.
     *
     * @param  list<PlanLine>  $lines
     * @return list<PlanLine>
     */
    private static function counted(array $lines): array
    {
        return array_values(array_filter($lines, static fn (array $line): bool => $line['quantity'] !== null));
    }

    /**
     * @param  list<PlanLine>  $lines
     */
    private static function totalOf(array $lines): int
    {
        return array_sum(array_map(static fn (array $line): int => (int) $line['quantity'], $lines));
    }

    /**
     * What the count changes in the stock value, in cents: the counted lines at their price (the article price when a
     * line has none) minus the stock now at the article price. Null when no price is known to value it with.
     * Quantities are in ten-thousandths.
     *
     * @param  list<PlanLine>  $counted
     */
    private static function valueDifference(?int $articleCost, int $onHand, array $counted): ?int
    {
        $after = 0;
        foreach ($counted as $line) {
            $cost = $line['unit_cost_cents'] ?? $articleCost;
            if ($cost === null) {
                return null;
            }
            $after += (int) $line['quantity'] * $cost;
        }
        if ($articleCost === null && $onHand !== 0) {
            return null;
        }

        return intdiv($after - $onHand * ($articleCost ?? 0), 10000);
    }

    /** A quantity from a cell ("40", "2,5"), in ten-thousandths; null when it is no number. */
    public static function quantity(string $text): ?int
    {
        $clean = str_replace(' ', '', $text);
        if (preg_match('/^-?\d{1,7}([.,]\d{1,4})?$/', $clean) !== 1) {
            return null;
        }

        return Quantity::parse($clean);
    }

    /** An amount in euros from a cell ("1,10", "€ 1.234,56", "1.10") in whole cents; null when it is no amount. */
    public static function cents(string $text): ?int
    {
        $amount = self::amount($text);

        return $amount === null ? null : intdiv($amount + 50, 100);
    }

    /** The same amount in ten-thousandths of a euro, for a price per unit of less than a cent. */
    public static function amount(string $text): ?int
    {
        $clean = str_replace(['€', ' ', "\u{a0}"], '', $text);
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
        }
        $clean = str_replace(',', '.', $clean);
        if (preg_match('/^\d{1,9}(\.\d{1,4})?$/', $clean) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $clean), 2, '');

        return (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');
    }

    /** A date as dd-mm-jjjj, dd/mm/jjjj, dd.mm.jjjj or jjjj-mm-dd (also with a time) to jjjj-mm-dd; null when it does not exist. */
    public static function date(string $text): ?string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[T ].*)?$/', $text, $match) === 1) {
            [, $year, $month, $day] = $match;
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $text, $match) === 1) {
            [, $day, $month, $year] = $match;
        } else {
            return null;
        }
        if (! checkdate((int) $month, (int) $day, (int) $year)) {
            return null;
        }

        return sprintf('%04d-%02d-%02d', (int) $year, (int) $month, (int) $day);
    }

    private static function euro(?int $cents): string
    {
        if ($cents === null) {
            return 'prijs onbekend';
        }

        return '€ '.number_format($cents / 100, 2, ',', '.');
    }
}
