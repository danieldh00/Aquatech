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
 * @phpstan-type Result array{line: int, code: string, name: string, status: string, problems: list<string>, warnings: list<string>, changes: list<array{label: string, from: string, to: string}>, value_difference_cents: int|null, article: ArticleBrief|null, lines: list<PlanLine>, note: string, expected: int|null}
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
            $groups[$key] ??= ['line' => $line, 'code' => $code, 'name' => '', 'status' => self::SKIPPED, 'problems' => [], 'warnings' => [], 'changes' => [], 'value_difference_cents' => null, 'article' => $found[$code] ?? null, 'lines' => [], 'note' => '', 'expected' => null];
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

        return array_values(array_map(fn (array $group): array => $this->judge($group, $levels, $showPrices), $groups));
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
                DB::transaction(fn () => $this->book($result['article'], $result['lines'], $note, $actor));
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
     * article becomes that of the last line with a price.
     *
     * @param  ArticleBrief  $article
     * @param  list<PlanLine>  $lines
     */
    private function book(array $article, array $lines, string $note, User $actor): void
    {
        $counted = array_values(array_filter($lines, static fn (array $line): bool => $line['quantity'] !== null));
        if ($counted !== []) {
            $total = array_sum(array_map(static fn (array $line): int => (int) $line['quantity'], $counted));
            $before = Quantity::parse($this->ledger->lockedLevel($article['id'])->on_hand);
            $delta = $total - $before;
            $single = count($counted) === 1;
            if (! $single || $delta !== 0) {
                $unitCost = $single && $counted[0]['unit_cost_cents'] !== null ? $counted[0]['unit_cost_cents'] : false;
                $movementId = $this->ledger->bookFor($article, $delta, StockMovement::COUNT, 'telling-excel', $note, $actor, $unitCost);
                if (! $single) {
                    $layers = [];
                    $previous = '';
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
                    $this->layers->replace($article['id'], $movementId, array_map(static fn (array $layer): array => [
                        'quantity' => $layer['quantity'],
                        'unit_cost_cents' => $layer['unit_cost_cents'],
                        'received_at' => $layer['date'] === '' ? $now : CarbonImmutable::parse($layer['date'].' 12:00:00', 'UTC'),
                    ], $layers));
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
     * @param  array<string, array{on_hand: string, reserved: string, min_qty: string, reorder_qty: string|null}>  $levels
     * @return Result
     */
    private function judge(array $group, array $levels, bool $showPrices): array
    {
        $article = $group['article'];
        if ($article === null) {
            return [...$group, 'status' => self::ERROR, 'problems' => [StockText::get('import_unknown', ['code' => $group['code']]), ...$group['problems']]];
        }
        $group['name'] = $article['name'];
        if ($article['archived']) {
            return [...$group, 'status' => self::ERROR, 'problems' => [StockText::get('import_archived'), ...$group['problems']]];
        }
        if ($article['is_group']) {
            return [...$group, 'status' => self::ERROR, 'problems' => [StockText::get('import_group'), ...$group['problems']]];
        }
        if ($group['problems'] !== []) {
            return [...$group, 'status' => self::ERROR];
        }
        $counted = array_values(array_filter($group['lines'], static fn (array $line): bool => $line['quantity'] !== null));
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
            $total = array_sum(array_map(static fn (array $line): int => (int) $line['quantity'], $counted));
            $onHand = isset($levels[$article['id']]) ? Quantity::parse($levels[$article['id']]['on_hand']) : 0;
            $difference = $total - $onHand;
            $valueDifference = self::valueDifference($article['cost_price_cents'], $onHand, $counted);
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
        $clean = str_replace(['€', ' ', "\u{a0}"], '', $text);
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            $clean = str_replace('.', '', $clean);
        }
        $clean = str_replace(',', '.', $clean);
        if (preg_match('/^\d{1,9}(\.\d{1,4})?$/', $clean) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $clean), 2, '');
        $tenThousandths = (int) $whole * 10000 + (int) str_pad($fraction, 4, '0');

        return intdiv($tenThousandths + 50, 100);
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
