<?php

namespace App\Domains\Stock\Booking;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\CountImport;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\ShelfGoods;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockText;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Books stock for many articles at once (Melding: TAK-0322): a receipt, a write-off or a count per article, one
 * movement each, exactly as the block "Mutatie boeken" of an article does (same ledger, same FIFO layers). The rows
 * come from the page or from the filled-in Excel file; the Excel file may also change the code of the supplier, the
 * minimum and maximum stock and the order unit. An empty cell never clears anything. First a check per article
 * (nothing written), then booking; an error in one line only stops that article.
 *
 * Freight (Melding: TAK-0679): "Transportkosten per eenheid" of a receipt goes on its layer, with source `handmatig`. The
 * kind `transport` reads the same file again and only puts that freight on the receipts that are booked already
 * (`BookedReceipts` finds them); it sets the amount, so reading a file twice adds nothing. A freight invoice always wins.
 *
 * @phpstan-import-type BookLine from BookArticles
 *
 * @phpstan-type BookRow array{code: string, quantity: string, cost_price: string, transport: string, supplier_code: string, manufacturer_code: string, min_qty: string, max_qty: string, order_qty: string, supplier: string}
 * @phpstan-type Fields array{supplier_code?: string, min_qty?: int, max_qty?: int, order_qty?: int}
 * @phpstan-type Plan array{line: int, code: string, name: string, status: string, problems: list<string>, warnings: list<string>, changes: list<array{label: string, from: string, to: string}>, value_difference_cents: int|null, article: BookLine|null, delta: int|null, unit_cost_cents: int|null, fields: Fields, link_id: string|null, target: int|null, off_shelf: array{quantity: int, text: string}|null, layer_id: string|null, freight_cents: int|null}
 */
final class BulkBooking
{
    public const string RECEIPT = 'ontvangst';

    public const string WRITE_OFF = 'afboeken';

    public const string COUNT = 'telling';

    /** Only the freight of receipts that are booked already; no stock moves. */
    public const string TRANSPORT = 'transport';

    public const array KINDS = [self::RECEIPT, self::WRITE_OFF, self::COUNT, self::TRANSPORT];

    /** More freight than this on one receipt (in cents) is a typing mistake. */
    private const int MAX_FREIGHT = 100_000_000;

    /** Reasons for a write-off. */
    public const array REASONS = ['correctie', 'breuk/verlies', 'eigen gebruik', 'telverschil'];

    public const int MAX_ROWS = 5000;

    /** Source of a movement of a batch: `bulk-boeken:<batch key>` (the column is 80 long). */
    public const string SOURCE_PREFIX = 'bulk-boeken:';

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly BookArticles $lines,
        private readonly StockLedger $ledger,
        private readonly ShelfGoods $shelfGoods,
        private readonly CostLayers $layers,
    ) {}

    /**
     * Checks the rows. Writes nothing.
     *
     * @param  list<BookRow>  $rows  in file order; line numbers start at 2 (row 1 is the heading)
     * @return list<Plan>
     */
    public function plan(string $kind, array $rows): array
    {
        $found = $this->articles->byCodes(array_values(array_filter(array_map(static fn (array $row): string => trim($row['code']), $rows), static fn (string $code): bool => $code !== '')));
        $current = $this->lines->byIds(array_values(array_map(static fn (array $article): string => $article['id'], $found)));
        $suppliers = $this->supplierIds($rows);
        $links = $this->links(array_keys($current));
        $offShelf = $kind === self::COUNT ? $this->offShelf($rows, $found, $current) : [];
        $receipts = $kind === self::RECEIPT || $kind === self::TRANSPORT ? BookedReceipts::of(array_keys($current)) : null;
        if ($kind === self::TRANSPORT) {
            $receipts?->choose(array_map(static fn (array $row): array => [
                'article_id' => $found[mb_strtoupper(trim($row['code']))]['id'] ?? '', 'quantity' => CountImport::quantity(trim($row['quantity'])), 'unit_cost_cents' => CountImport::cents(trim($row['cost_price'])),
            ], $rows));
        }
        $seen = [];
        $plans = [];
        foreach ($rows as $index => $row) {
            $code = mb_strtoupper(trim($row['code']));
            if ($code === '') {
                continue;
            }
            $article = $found[$code] ?? null;
            $line = isset($found[$code]) ? ($current[$found[$code]['id']] ?? null) : null;
            $plan = ['line' => $index + 2, 'code' => $code, 'name' => '', 'status' => CountImport::SKIPPED, 'problems' => [], 'warnings' => [], 'changes' => [], 'value_difference_cents' => null, 'article' => $line, 'delta' => null, 'unit_cost_cents' => null, 'fields' => [], 'link_id' => null, 'target' => null, 'off_shelf' => $line === null ? null : ($offShelf[$line['id']] ?? null), 'layer_id' => null, 'freight_cents' => null];
            if ($article === null || $line === null) {
                $plan['status'] = CountImport::ERROR;
                $plan['problems'][] = StockText::get('import_unknown', ['code' => $code]);
                $plans[] = $plan;

                continue;
            }
            $plan['name'] = $line['name'];
            if (! $article['bookable'] || $article['is_group']) {
                $plan['status'] = CountImport::ERROR;
                $plan['problems'][] = StockText::get(! $article['bookable'] ? 'import_archived' : 'import_group');
                $plans[] = $plan;

                continue;
            }
            if (isset($seen[$line['id']])) {
                $plan['status'] = CountImport::ERROR;
                $plan['problems'][] = StockText::get('book_duplicate', ['line' => $seen[$line['id']]]);
                $plans[] = $plan;

                continue;
            }
            $seen[$line['id']] = $index + 2;
            $plans[] = $kind === self::TRANSPORT && $receipts !== null ? $this->judgeFreight($plan, $row, $line, $receipts)
                : $this->judge($plan, $kind, $row, $line, $suppliers, $links[$line['id']] ?? [], $receipts);
        }

        return $plans;
    }

    /**
     * What is off the shelf but not booked off yet, for the articles counted in these rows (ADR 0180).
     *
     * @param  list<BookRow>  $rows
     * @param  array<string, array{id: string}>  $found  code => article
     * @param  array<string, BookLine>  $current  article id => line
     * @return array<string, array{quantity: int, text: string}>
     */
    private function offShelf(array $rows, array $found, array $current): array
    {
        $counts = [];
        foreach ($rows as $row) {
            $articleId = $found[mb_strtoupper(trim($row['code']))]['id'] ?? '';
            $counted = CountImport::quantity(trim($row['quantity']));
            if (isset($current[$articleId]) && $counted !== null) {
                $counts[$articleId] ??= ['counted' => $counted, 'on_hand' => $current[$articleId]['on_hand']];
            }
        }

        return $this->shelfGoods->counting($counts);
    }

    /**
     * Books every article with status "wijzigt", one transaction per article. Returns how many were booked and which
     * failed. With a batch key (Melding: TAK-0333) every movement gets the source `bulk-boeken:<key>` and an article
     * already booked under that key is skipped, so sending the same batch again after a broken request books each
     * article once; `already_booked` lists the skipped ones. `receipts` is how many receipts that key has: a line that only
     * changes other fields counts as booked, but leaves no receipt to keep files with (Melding: TAK-0689).
     *
     * @param  list<Plan>  $plans
     * @return array{updated: int, failed: list<array{line: int, code: string, message: string}>, booked: list<array{line: int, code: string}>, already_booked: list<array{line: int, code: string}>, receipts: int}
     */
    public function apply(string $kind, string $reason, string $note, array $plans, User $actor, ?string $batch = null): array
    {
        $updated = 0;
        $failed = [];
        $booked = [];
        $already = [];
        $source = $batch === null || $batch === '' ? 'bulk-boeken' : self::SOURCE_PREFIX.$batch;
        $text = self::movementNote($kind, $reason, $note);
        foreach ($plans as $plan) {
            if ($plan['status'] !== CountImport::CHANGES || $plan['article'] === null) {
                continue;
            }
            try {
                $done = DB::transaction(fn (): bool => $this->book($kind, $plan, $text, $actor, $source, $source !== 'bulk-boeken'));
                if ($done) {
                    $updated++;
                    $booked[] = ['line' => $plan['line'], 'code' => $plan['code']];
                } else {
                    $already[] = ['line' => $plan['line'], 'code' => $plan['code']];
                }
            } catch (StockException $error) {
                $failed[] = ['line' => $plan['line'], 'code' => $plan['code'], 'message' => $error->getMessage()];
            } catch (Throwable $error) {
                // One article must not stop the rest, which would leave the user without a list of what was booked.
                report($error);
                $failed[] = ['line' => $plan['line'], 'code' => $plan['code'], 'message' => StockText::get('book_failed')];
            }
        }

        $receipts = $kind === self::RECEIPT && $source !== 'bulk-boeken' ? StockMovement::query()->where('source', $source)->where('kind', StockMovement::RECEIPT)->count() : 0;

        return ['updated' => $updated, 'failed' => $failed, 'booked' => $booked, 'already_booked' => $already, 'receipts' => $receipts];
    }

    public static function movementNote(string $kind, string $reason, string $note): string
    {
        $parts = match ($kind) {
            self::WRITE_OFF => ['Afboeken: '.$reason, $note],
            self::COUNT => ['Geteld', $note],
            default => [$note],
        };

        return mb_substr(implode(' — ', array_filter($parts, static fn (string $part): bool => $part !== '')), 0, 300);
    }

    /**
     * @param  Plan  $plan
     * @return bool false when the article was already booked under this batch key
     */
    private function book(string $kind, array $plan, string $note, User $actor, string $source, bool $once): bool
    {
        $article = $plan['article'];
        if ($article === null) {
            return false;
        }
        $brief = $this->articles->byIds([$article['id']])[$article['id']] ?? null;
        if ($brief === null) {
            throw new StockException(StockText::get('not_found'));
        }
        // The lock on the stock row also serialises two requests with the same batch key.
        $level = $this->ledger->lockedLevel($article['id']);
        if ($once && StockMovement::query()->where('article_id', $article['id'])->where('source', $source)->exists()) {
            return false;
        }
        if ($plan['layer_id'] !== null) {
            return $this->bookFreight($plan['layer_id'], $plan['freight_cents'] ?? 0);
        }
        $delta = $plan['delta'];
        $movementId = null;
        if ($plan['target'] !== null) {
            // A count sets the stock to the counted quantity: take the difference from the locked stock now, not from the check.
            // The same for what is off the shelf: a nacalculatie or shipment booked since the check is off the stock already.
            $onHand = Quantity::parse($level->on_hand);
            $offShelf = $onHand === $article['on_hand'] ? $plan['off_shelf']
                : ($this->shelfGoods->counting([$article['id'] => ['counted' => $plan['target'], 'on_hand' => $onHand]])[$article['id']] ?? null);
            $delta = $plan['target'] + ($offShelf['quantity'] ?? 0) - $onHand;
            if ($offShelf !== null) {
                // The sentence starts with "Geteld" itself, so it takes the place of that word in front of the user's own note.
                $own = preg_replace('/^Geteld( — |$)/u', '', $note) ?? $note;
                $note = mb_substr(implode(' — ', array_filter([StockText::get('off_shelf_note', ['counted' => Quantity::format($plan['target']), 'goods' => $offShelf['text']]), $own])), 0, 300);
            }
        }
        if ($delta !== null && $delta !== 0) {
            $movementKind = match ($kind) {
                self::RECEIPT => StockMovement::RECEIPT,
                self::WRITE_OFF => StockMovement::CORRECTION,
                default => StockMovement::COUNT,
            };
            $movementId = $this->ledger->bookFor($brief, $delta, $movementKind, $source, $note, $actor, $plan['unit_cost_cents'] ?? false);
        }
        if ($plan['unit_cost_cents'] !== null && $plan['unit_cost_cents'] !== $article['cost_price_cents']) {
            $this->articles->setCostPrice($article['id'], $plan['unit_cost_cents'], $actor->id, $kind === self::RECEIPT ? 'ontvangst' : 'telling');
        }
        // After the price: a sale price that follows the new purchase price must not follow the freight too.
        $layerId = $movementId === null || $plan['freight_cents'] === null ? null : StockLayer::query()->where('movement_id', $movementId)->value('id');
        if (is_string($layerId)) {
            $this->layers->setFreight($layerId, $plan['freight_cents'] ?? 0, CostLayers::MANUAL);
        }
        $this->updateFields($article, $plan['fields'], $plan['link_id']);

        return true;
    }

    /** Puts freight on a booked receipt, unless a freight invoice was booked on it since the check. */
    private function bookFreight(string $layerId, int $freightCents): bool
    {
        $layer = StockLayer::query()->select(['id', 'freight_source'])->whereKey($layerId)->lockForUpdate()->first();
        if ($layer === null || $layer->freight_source === CostLayers::INVOICE) {
            throw new StockException(StockText::get($layer === null ? 'not_found' : 'book_freight_invoiced'));
        }
        $this->layers->setFreight($layer->id, $freightCents, CostLayers::MANUAL);

        return true;
    }

    /**
     * @param  BookLine  $article
     * @param  Fields  $fields
     */
    private function updateFields(array $article, array $fields, ?string $linkId): void
    {
        if (isset($fields['min_qty']) || isset($fields['max_qty'])) {
            $level = $this->ledger->lockedLevel($article['id']);
            $update = ['updated_at' => now()];
            if (isset($fields['min_qty'])) {
                $update['min_qty'] = Quantity::forDatabase($fields['min_qty']);
            }
            if (isset($fields['max_qty'])) {
                $update['reorder_qty'] = Quantity::forDatabase($fields['max_qty']);
            }
            StockLevel::query()->whereKey($level->id)->update($update);
        }
        $link = [];
        if (isset($fields['supplier_code'])) {
            $link['supplier_sku'] = $fields['supplier_code'];
        }
        if (isset($fields['order_qty'])) {
            $link['order_qty'] = $fields['order_qty'];
        }
        if ($link !== [] && $linkId !== null) {
            ArticleSupplier::query()->whereKey($linkId)->update($link);
        }
    }

    /**
     * @param  Plan  $plan
     * @param  BookRow  $row
     * @param  BookLine  $line
     * @param  array<string, string>  $suppliers  upper-case supplier name => id
     * @param  list<ArticleSupplier>  $links  supplier lines of the article
     * @return Plan
     */
    private function judge(array $plan, string $kind, array $row, array $line, array $suppliers, array $links, ?BookedReceipts $receipts): array
    {
        $problems = [];
        $quantity = null;
        $text = trim($row['quantity']);
        if ($text !== '') {
            $quantity = CountImport::quantity($text);
            if ($quantity === null) {
                $problems[] = StockText::get('book_quantity', ['value' => $text]);
            } elseif ($quantity < 0 || ($quantity === 0 && $kind !== self::COUNT)) {
                $problems[] = StockText::get($kind === self::COUNT ? 'book_count_negative' : 'book_positive');
            }
        }
        $cost = null;
        $costText = trim($row['cost_price']);
        // A price only counts with a quantity of a receipt or a count; the exported file carries the current price on every line.
        if ($costText !== '' && $quantity !== null && $kind !== self::WRITE_OFF) {
            $cost = CountImport::cents($costText);
            if ($cost === null) {
                $problems[] = StockText::get('book_cost', ['value' => $costText]);
            }
        }
        $freight = $kind === self::RECEIPT && $quantity !== null ? $this->freight(self::ownFreight($row, $line), $quantity, $problems) : null;
        [$fields, $linkId] = $this->fields($row, $line, $suppliers, $links, $problems);
        if ($problems !== []) {
            return [...$plan, 'status' => CountImport::ERROR, 'problems' => $problems];
        }

        $changes = [];
        $delta = null;
        $valueCents = null;
        $warnings = $this->ignoredCode($row, $suppliers, $links, $line);
        if ($quantity !== null) {
            $delta = match ($kind) {
                self::RECEIPT => $quantity,
                self::WRITE_OFF => -$quantity,
                default => $quantity + ($plan['off_shelf']['quantity'] ?? 0) - $line['on_hand'],
            };
            $after = $line['on_hand'] + $delta;
            if ($plan['off_shelf'] !== null) {
                $warnings[] = StockText::get('off_shelf_added', ['goods' => $plan['off_shelf']['text']]);
                if ($delta > 0) {
                    $warnings[] = StockText::get('off_shelf_above');
                }
            }
            if ($after < 0) {
                $warnings[] = StockText::get('book_negative', ['stock' => Quantity::format($after)]);
            }
            if ($delta !== 0) {
                $unit = $cost ?? $line['cost_price_cents'];
                // Without an amount in the file the booking estimates the freight of a receipt (CostLayers::estimateFreight()).
                $last = $kind === self::RECEIPT ? $line['freight_last'] : null;
                $estimate = $last === null ? 0 : CostLayers::freightShare($last['cents'], $last['quantity'], $quantity);
                $valueCents = $unit === null ? null : intdiv($delta * $unit, Quantity::SCALE) + ($freight ?? $estimate);
            }
            $booked = $kind === self::RECEIPT ? $receipts?->recent($line['id'], $quantity, $cost ?? $line['cost_price_cents']) : null;
            if ($booked !== null) {
                $warnings[] = StockText::get('book_received_before', ['date' => $booked, 'quantity' => Quantity::format($quantity)]);
            }
            $changes[] = ['label' => 'Voorraad', 'from' => Quantity::format($line['on_hand']), 'to' => Quantity::format($after).($delta === 0 ? '' : ' ('.($delta > 0 ? '+' : '').Quantity::format($delta).')')];
            if ($cost !== null && $cost !== $line['cost_price_cents']) {
                $changes[] = ['label' => 'Inkoopprijs', 'from' => self::euro($line['cost_price_cents']), 'to' => self::euro($cost)];
            }
            if ($freight !== null && ! self::sameFreight($row, $line)) {
                $changes[] = ['label' => 'Transportkosten per eenheid', 'from' => $line['freight_unit'] === null ? self::euro($line['transport_cost_cents'], 'leeg') : self::unitAmount($line['freight_unit']), 'to' => self::perUnit($freight, $quantity)];
            }
        }
        foreach ($fields as $name => $new) {
            $changes[] = self::fieldChange($name, $new, $line);
        }
        $changed = $changes !== [] && ($delta !== 0 || $fields !== [] || ($cost !== null && $cost !== $line['cost_price_cents']));
        if ($quantity === null && $fields === []) {
            return [...$plan, 'status' => CountImport::SKIPPED, 'warnings' => [StockText::get('book_no_quantity'), ...$warnings]];
        }

        return [...$plan, 'status' => $changed ? CountImport::CHANGES : CountImport::UNCHANGED, 'warnings' => $warnings, 'changes' => $changed ? $changes : [], 'value_difference_cents' => $changed ? $valueCents : null, 'delta' => $delta, 'unit_cost_cents' => $cost, 'fields' => $fields, 'link_id' => $linkId, 'target' => $kind === self::COUNT ? $quantity : null, 'freight_cents' => $freight];
    }

    /**
     * A line of the kind `transport`: which booked receipt it belongs to and what its freight becomes.
     *
     * @param  Plan  $plan
     * @param  BookRow  $row
     * @param  BookLine  $line
     * @return Plan
     */
    private function judgeFreight(array $plan, array $row, array $line, BookedReceipts $receipts): array
    {
        $text = trim($row['quantity']);
        $quantity = CountImport::quantity($text);
        // Without a quantity the line is the article as it was downloaded, unless another amount was filled in.
        if (trim($row['transport']) === '' || ($text === '' && self::sameFreight($row, $line))) {
            return [...$plan, 'warnings' => [StockText::get('book_no_freight')]];
        }
        $problems = [];
        if ($text !== '' && ($quantity === null || $quantity <= 0)) {
            $problems[] = StockText::get($quantity === null ? 'book_quantity' : 'book_positive', ['value' => $text]);
        }
        $matches = $problems === [] ? $receipts->matching($line['id'], $quantity, CountImport::cents(trim($row['cost_price']))) : [];
        if ($problems === [] && count($matches) !== 1) {
            $problems[] = match (true) {
                $matches === [] => StockText::get('book_freight_none', ['quantity' => $quantity === null ? '' : ' van '.Quantity::format($quantity)]),
                $quantity === null => StockText::get('book_freight_which', ['count' => (string) count($matches)]),
                default => StockText::get('book_freight_same', ['count' => (string) count($matches), 'quantity' => Quantity::format($quantity)]),
            };
        }
        $layer = $matches[0] ?? null;
        $freight = $problems === [] ? $this->freight($row['transport'], $layer['quantity'], $problems) : null;
        if ($problems !== [] || $layer === null || $freight === null) {
            return [...$plan, 'status' => CountImport::ERROR, 'problems' => $problems];
        }
        if ($layer['freight_source'] === CostLayers::INVOICE) {
            return [...$plan, 'status' => CountImport::UNCHANGED, 'warnings' => [StockText::get('book_freight_invoiced')]];
        }
        // An estimate that is no whole ten-thousandth per unit stays when the file shows that same rounded amount.
        $same = $layer['freight_cents'] !== null && BookArticles::freightUnit($layer['freight_cents'], $layer['quantity']) === CountImport::amount(trim($row['transport']));
        if ($same || $layer['freight_cents'] === $freight) {
            return [...$plan, 'status' => CountImport::UNCHANGED, 'freight_cents' => $layer['freight_cents']];
        }
        $left = static fn (?int $cents): int => CostLayers::freightShare($cents ?? 0, $layer['quantity'], $layer['remaining']);

        return [...$plan,
            'status' => CountImport::CHANGES,
            'changes' => [[
                'label' => 'Transportkosten per eenheid (ontvangst '.$layer['date'].', '.Quantity::format($layer['quantity']).' stuks)',
                'from' => $layer['freight_cents'] === null ? 'leeg' : self::perUnit($layer['freight_cents'], $layer['quantity']),
                'to' => self::perUnit($freight, $layer['quantity']),
            ]],
            'value_difference_cents' => $layer['unit_cost_cents'] === null ? null : $left($freight) - $left($layer['freight_cents']),
            'layer_id' => $layer['id'],
            'freight_cents' => $freight,
        ];
    }

    /**
     * Whether the freight cell holds what the downloaded file filled in.
     *
     * @param  BookRow  $row
     * @param  BookLine  $line
     */
    private static function sameFreight(array $row, array $line): bool
    {
        $before = $line['freight_unit'] ?? ($line['transport_cost_cents'] === null ? null : $line['transport_cost_cents'] * 100);

        return $before !== null && CountImport::amount(trim($row['transport'])) === $before;
    }

    /**
     * The freight cell of a receipt; empty when it is the untouched estimate, because CostLayers then works out the exact one.
     *
     * @param  BookRow  $row
     * @param  BookLine  $line
     */
    private static function ownFreight(array $row, array $line): string
    {
        return $line['freight_unit'] !== null && self::sameFreight($row, $line) ? '' : $row['transport'];
    }

    /**
     * The freight of a whole receipt in cents, from the amount per unit in the file (up to four decimals, so a small amount
     * per unit still adds up to the invoice); null for an empty cell.
     *
     * @param  list<string>  $problems
     */
    private function freight(string $text, int $quantity, array &$problems): ?int
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $perUnit = CountImport::amount($text);
        $freight = $perUnit === null ? null : round($perUnit * $quantity / (100 * Quantity::SCALE));
        if ($freight === null || $freight > self::MAX_FREIGHT) {
            $problems[] = StockText::get('book_freight', ['value' => $text]);

            return null;
        }

        return (int) $freight;
    }

    /**
     * The article fields that the row changes: only filled cells that differ from what the article has now.
     *
     * @param  BookRow  $row
     * @param  BookLine  $line
     * @param  array<string, string>  $suppliers
     * @param  list<ArticleSupplier>  $links
     * @param  list<string>  $problems
     * @return array{Fields, string|null} the changed fields and the supplier line they belong to
     */
    private function fields(array $row, array $line, array $suppliers, array $links, array &$problems): array
    {
        $fields = [];
        $minimum = $this->amount($row['min_qty'], 'Minimum voorraad', $problems);
        if ($minimum !== null && $minimum !== $line['min_qty']) {
            $fields['min_qty'] = $minimum;
        }
        $maximum = $this->amount($row['max_qty'], 'Maximum voorraad', $problems);
        if ($maximum !== null && $maximum !== $line['max_qty']) {
            $fields['max_qty'] = $maximum;
        }
        $orderText = trim($row['order_qty']);
        $order = null;
        if ($orderText !== '') {
            $order = CountImport::quantity($orderText);
            if ($order === null || $order < Quantity::SCALE || $order % Quantity::SCALE !== 0 || $order > 1_000_000 * Quantity::SCALE) {
                $problems[] = StockText::get('book_order_qty', ['value' => $orderText]);
                $order = null;
            } else {
                $order = intdiv($order, Quantity::SCALE);
            }
        }
        $supplierCode = trim($row['supplier_code']);
        if (mb_strlen($supplierCode) > 60) {
            $problems[] = StockText::get('book_supplier_code_long');
            $supplierCode = '';
        }

        $link = $this->targetLink($row['supplier'], $suppliers, $links, $line);
        $wantsLink = ($supplierCode !== '' && $supplierCode !== $line['supplier_code']) || ($order !== null && $order !== $line['order_qty']);
        if ($wantsLink && $link === null) {
            // The exported file names the supplier of the line; one that is no longer linked only matters when a field of it changes.
            $supplier = trim($row['supplier']);
            $problems[] = $supplier === '' ? StockText::get('book_no_supplier') : StockText::get('book_supplier_unlinked', ['supplier' => $supplier]);
        }
        if ($link !== null) {
            $current = $link->id === $line['supplier_link_id'] ? $line : null;
            $currentSku = $current['supplier_code'] ?? $link->supplier_sku;
            $currentOrder = $current['order_qty'] ?? $link->order_qty;
            if ($supplierCode !== '' && $supplierCode !== $currentSku) {
                $fields['supplier_code'] = $supplierCode;
            }
            if ($order !== null && $order !== $currentOrder) {
                $fields['order_qty'] = $order;
            }
        }

        return [$fields, $link?->id];
    }

    /**
     * A column "Fabrikantcode" is not read here. An older file has the code of the supplier in it, as it was downloaded;
     * anything else in it would be lost without a word.
     *
     * @param  BookRow  $row
     * @param  array<string, string>  $suppliers
     * @param  list<ArticleSupplier>  $links
     * @param  BookLine  $line
     * @return list<string>
     */
    private function ignoredCode(array $row, array $suppliers, array $links, array $line): array
    {
        $code = trim($row['manufacturer_code']);
        if ($code === '' || $code === $line['supplier_code'] || $code === $this->targetLink($row['supplier'], $suppliers, $links, $line)?->supplier_sku) {
            return [];
        }

        return [StockText::get('book_manufacturer_ignored', ['code' => mb_substr($code, 0, 60)])];
    }

    /**
     * The supplier line a row's supplier code and order unit belong to: the one named in the Leverancier column,
     * else the one the page shows (preferred, else first).
     *
     * @param  array<string, string>  $suppliers
     * @param  list<ArticleSupplier>  $links
     * @param  BookLine  $line
     */
    private function targetLink(string $supplier, array $suppliers, array $links, array $line): ?ArticleSupplier
    {
        $name = mb_strtoupper(trim($supplier));
        if ($name === '') {
            foreach ($links as $link) {
                if ($link->id === $line['supplier_link_id']) {
                    return $link;
                }
            }

            return null;
        }
        $supplierId = $suppliers[$name] ?? null;
        foreach ($links as $link) {
            if ($link->supplier_id === $supplierId) {
                return $link;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $problems
     */
    private function amount(string $text, string $label, array &$problems): ?int
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $value = CountImport::quantity($text);
        if ($value === null || $value < 0) {
            $problems[] = StockText::get('book_amount', ['label' => $label, 'value' => $text]);

            return null;
        }

        return $value;
    }

    /**
     * @param  list<BookRow>  $rows
     * @return array<string, string> upper-case supplier name => id
     */
    private function supplierIds(array $rows): array
    {
        $names = array_values(array_unique(array_filter(array_map(static fn (array $row): string => mb_strtoupper(trim($row['supplier'])), $rows))));
        if ($names === []) {
            return [];
        }
        $ids = [];
        foreach (Supplier::query()->select(['id', 'name'])->whereIn(DB::raw('upper(name)'), $names)->get() as $supplier) {
            $ids[mb_strtoupper($supplier->name)] = $supplier->id;
        }

        return $ids;
    }

    /**
     * @param  list<string>  $articleIds
     * @return array<string, list<ArticleSupplier>>
     */
    private function links(array $articleIds): array
    {
        $links = [];
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            foreach (ArticleSupplier::query()->whereIn('article_id', $chunk)->orderByDesc('preferred')->orderBy('id')->get() as $link) {
                $links[$link->article_id][] = $link;
            }
        }

        return $links;
    }

    /**
     * @param  BookLine  $line
     * @return array{label: string, from: string, to: string}
     */
    private static function fieldChange(string $name, string|int $value, array $line): array
    {
        return match ($name) {
            'min_qty' => ['label' => 'Minimum voorraad', 'from' => Quantity::format($line['min_qty']), 'to' => Quantity::format((int) $value)],
            'max_qty' => ['label' => 'Maximum voorraad', 'from' => $line['max_qty'] === null ? '' : Quantity::format($line['max_qty']), 'to' => Quantity::format((int) $value)],
            'order_qty' => ['label' => 'Bestellen per', 'from' => (string) ($line['order_qty'] ?? ''), 'to' => (string) $value],
            default => ['label' => 'Leverancierscode', 'from' => $line['supplier_code'], 'to' => (string) $value],
        };
    }

    private static function euro(?int $cents, string $unknown = 'prijs onbekend'): string
    {
        return $cents === null ? $unknown : '€ '.number_format($cents / 100, 2, ',', '.');
    }

    /** Freight of a whole receipt as an amount per unit: two decimals, or up to four when it needs them. */
    private static function perUnit(int $freightCents, int $quantity): string
    {
        return self::unitAmount(BookArticles::freightUnit($freightCents, $quantity));
    }

    /** Ten-thousandths of a euro: two decimals, or four when it needs them. */
    private static function unitAmount(int $amount): string
    {
        return '€ '.(string) preg_replace('/00$/', '', number_format($amount / 10000, 4, ',', '.'));
    }
}
