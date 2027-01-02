<?php

namespace App\Domains\StartData;

use App\Domains\Stock\StockTakeover;

/**
 * What a takeover of article data did, or would do, as lines for the person at the server.
 *
 * @phpstan-import-type Stock from StockTakeover
 */
final class ArticleDataReport
{
    /** Always shown; the other tables only when something differs. */
    private const array ALWAYS = ['articles', 'suppliers', 'article_suppliers', 'supplier_prices', 'item_categories', 'article_spec_values', 'article_images', 'article_documents', 'stock_levels'];

    private const int NAMES_SHOWN = 30;

    /** The last moment this Hub was equal to another one, or null. */
    public ?string $equalSince = null;

    /** @var list<string> what makes it impossible */
    public array $blockers = [];

    /** @var array<string, array{int, int, int, int, int}> */
    private array $tables = [];

    /** @var array<string, list<string>> */
    private array $own = [];

    /** @var list<string> */
    private array $notes = [];

    /** @var list<string> */
    private array $stockLines = [];

    private int $stockChanged = 0;

    public function __construct(private readonly bool $trial) {}

    public function table(string $table, int $theirs, int $mine, int $new, int $different, int $gone): void
    {
        $this->tables[$table] = [$theirs, $mine, $new, $different, $gone];
    }

    /**
     * @param  list<string>  $labels
     */
    public function own(string $what, array $labels): void
    {
        if ($labels !== []) {
            $this->own[$what] = $labels;
        }
    }

    public function hasOwn(): bool
    {
        return $this->own !== [];
    }

    /**
     * @return list<string>
     */
    public function ownLines(): array
    {
        return array_map(static fn (string $what, array $labels): string => "  {$what}: ".self::names($labels), array_keys($this->own), $this->own);
    }

    public function notes(mixed $notes): void
    {
        $notes = is_array($notes) ? $notes : [];
        $counts = $notes['open_counts'] ?? 0;
        $orders = $notes['open_purchase_orders'] ?? 0;
        $codes = array_values(array_filter(is_array($notes['moved_by_documents'] ?? null) ? $notes['moved_by_documents'] : [], is_string(...)));
        if (is_int($counts) && $counts > 0) {
            $this->notes[] = "in de andere Hub loopt nog een telling ({$counts}): wat daar geteld is staat nog niet in de voorraad";
        }
        if (is_int($orders) && $orders > 0) {
            $this->notes[] = "in de andere Hub staan {$orders} open inkooporders; die blijven daar";
        }
        if ($codes !== []) {
            $this->notes[] = 'de voorraad van deze artikelen is daar ook door (test)bestellingen of werkorders veranderd, kijk die na: '.self::names($codes);
        }
    }

    /**
     * @param  array<string, Stock>  $before
     * @param  array<string, Stock>  $after
     */
    public function stock(array $before, array $after, int $changed): void
    {
        $this->stockChanged = $changed;
        foreach (['was hier' => $before, 'andere Hub, nu ook hier' => $after] as $when => $stock) {
            $totals = StockTakeover::totals($stock);
            $this->stockLines[] = sprintf('  %s: %d artikelen met voorraad, %s stuks, waarde € %s%s', $when, $totals['articles'], str_replace('.', ',', $totals['pieces']),
                number_format($totals['value_cents'] / 100, 2, ',', '.'), $totals['negative'] > 0 ? ", waarvan {$totals['negative']} artikelen onder nul" : '');
        }
    }

    /**
     * @return array<string, int>
     */
    public function forAuditLog(): array
    {
        return [
            'articles' => $this->tables['articles'][0] ?? 0, 'suppliers' => $this->tables['suppliers'][0] ?? 0, 'stock_changed' => $this->stockChanged,
            'added' => array_sum(array_column($this->tables, 2)), 'replaced' => array_sum(array_column($this->tables, 3)), 'deleted' => array_sum(array_column($this->tables, 4)),
        ];
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [$this->trial ? 'PROEFRONDE: er is niets gewijzigd.' : 'De artikelgegevens zijn overgenomen.'];
        $lines[] = 'Deze Hub was voor het laatst gelijk: '.($this->equalSince ?? 'nooit');
        $lines[] = sprintf('%-28s %10s %10s %8s %8s %8s', 'tabel', 'andere Hub', 'was hier', 'nieuw', 'anders', 'weg');
        foreach ($this->tables as $table => $numbers) {
            if (in_array($table, self::ALWAYS, true) || $numbers[2] + $numbers[3] + $numbers[4] > 0) {
                $lines[] = sprintf('%-28s %10d %10d %8d %8d %8d', $table, ...$numbers);
            }
        }
        if ($this->stockLines !== []) {
            array_push($lines, 'Voorraad', ...$this->stockLines);
        }
        if ($this->own !== []) {
            array_push($lines, 'In deze Hub zelf gewijzigd sindsdien, en '.($this->trial ? 'dat zou vervangen worden (kan alleen met --vervangen):' : 'vervangen:'), ...$this->ownLines());
        }
        foreach ($this->notes as $note) {
            $lines[] = "Let op: {$note}";
        }
        foreach ($this->blockers as $blocker) {
            $lines[] = "STAAT IN DE WEG: {$blocker}";
        }
        $lines[] = match (true) {
            $this->blockers !== [] => 'Uitkomst: overnemen kan nog niet.',
            $this->trial => 'Uitkomst: overnemen kan; na afloop was elke rij en alle voorraad gelijk.',
            default => 'Uitkomst: elke rij en alle voorraad is gelijk aan de andere Hub.',
        };

        return $lines;
    }

    /**
     * @param  list<string>  $labels
     */
    private static function names(array $labels): string
    {
        $more = count($labels) - self::NAMES_SHOWN;

        return count($labels).' ('.implode('; ', array_slice($labels, 0, self::NAMES_SHOWN)).($more > 0 ? "; en nog {$more}" : '').')';
    }
}
