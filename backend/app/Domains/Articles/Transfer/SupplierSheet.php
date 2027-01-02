<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\ArticleText;
use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Support\Str;

/**
 * The sheet "Leveranciers" of the article file: one row per article per supplier (Melding: TAK-0674). A new pair adds a supplier,
 * an existing one is updated; an empty cell changes nothing and a missing row removes nothing. The same limits as the card
 * "Leveranciers" of the article screen apply; packs, product name and note of a supplier stay as they are.
 *
 * @phpstan-import-type ImportTarget from ArticleImportPlan
 *
 * @phpstan-type Link array{supplier_id: string, name: string, supplier_sku: string, cost_price_cents: int|null, order_qty: int, lead_days: int|null, lead_days_min: int|null, preferred: bool}
 * @phpstan-type SupplierPlan array{line: int, problems: list<string>, changes: list<array{field: string, label: string, from: string, to: string}>, writes: array<string, array<string, bool|int|string|null>>}
 */
final class SupplierSheet
{
    public const string NAME = 'Leveranciers';

    private const int MAX_SUPPLIERS = 20;

    /** @var list<array{id: string, name: string, archived: bool, price_factor: string|null}> */
    private array $choices = [];

    public function __construct(private readonly SupplierDirectory $suppliers) {}

    /**
     * @return list<TransferField>
     */
    public static function fields(): array
    {
        return [
            new TransferField('code', 'Code', ['artikelcode'], 'UD.KBI.20.12', 'Verplicht. De code van het artikel; meer regels met dezelfde code = meer leveranciers.', true),
            new TransferField('supplier', 'Leverancier', ['naam leverancier'], 'Voorbeeld BV', 'De naam zoals bij Inkoop > Leveranciers. Staat hij nog niet bij het artikel, dan komt hij erbij.', true),
            new TransferField('sku', 'Leverancierscode', ['artikelnummer leverancier', 'artikelnr leverancier', 'artikelcode leverancier'], '601020', 'De code die deze leverancier voor het artikel gebruikt. Niet de EAN-code en niet de Fabrikantcode.'),
            new TransferField('cost_price', 'Inkoopprijs (€)', ['inkoopprijs'], '8,50', 'Prijs bij deze leverancier, excl. btw. Leeg bij een nieuwe leverancier = de inkoopprijs van het artikel.'),
            new TransferField('order_qty', 'Bestellen per inkoop', ['bestellen per'], '10', 'Zo veel stuks tegelijk koop je bij deze leverancier in. Niet het aantal voor klanten in de webshop.'),
            new TransferField('lead_days', 'Levertijd (dagen)', ['levertijd'], '3 tot 5', 'Een aantal dagen, of een bereik zoals 3 tot 5.'),
            new TransferField('preferred', 'Voorkeur', ['voorkeursleverancier'], 'ja', 'ja of nee; één ja per artikel. De eerste leverancier van een artikel wordt vanzelf de voorkeur.'),
        ];
    }

    /**
     * The headings of the export: those of the import, and the article name to recognise the row by.
     *
     * @return list<string>
     */
    public static function header(): array
    {
        $labels = array_map(static fn (TransferField $field): string => $field->label, self::fields());
        array_splice($labels, 1, 0, ['Naam']);

        return $labels;
    }

    /**
     * All supplier lines of the articles, preferred first; an article without one gets a row to fill in.
     *
     * @param  array<string, array{code: string, name: string, archived: bool}>  $articles  by id, in the order of the file
     * @return list<list<bool|float|int|string|null>>
     */
    public function rows(array $articles): array
    {
        $this->choices = $this->suppliers->choices();
        $links = $this->links(array_keys($articles));
        $rows = [];
        foreach ($articles as $id => $article) {
            foreach ($links[$id] ?? [] as $link) {
                $rows[] = [
                    $article['code'], $article['name'], $link['name'], $link['supplier_sku'],
                    $link['cost_price_cents'] === null ? null : round($link['cost_price_cents'] / 100, 2), $link['order_qty'],
                    $link['lead_days'] !== null && $link['lead_days_min'] === $link['lead_days'] ? $link['lead_days'] : self::leadText($link['lead_days_min'], $link['lead_days']),
                    $link['preferred'] ? 'ja' : 'nee',
                ];
            }
            if (! isset($links[$id]) && ! $article['archived']) {
                $rows[] = [$article['code'], $article['name'], '', '', null, null, null, ''];
            }
        }

        return $rows;
    }

    /**
     * What the sheet changes per article. Writes nothing.
     *
     * @param  list<array{line: int, values: array<string, string>}>  $lines
     * @param  array<string, ImportTarget>  $existing  by lower case code
     * @param  array<string, int|null>  $costPrices  the purchase price of the article row, by lower case code; also holds the new articles of the file
     * @return array<string, SupplierPlan> by lower case code
     */
    public function plan(array $lines, array $existing, array $costPrices): array
    {
        $this->choices = $this->suppliers->choices();
        $perArticle = [];
        foreach ($lines as $line) {
            // A row that the export made for an article without a supplier, and that nobody filled in.
            if (array_filter(array_diff_key($line['values'], ['code' => true]), static fn (string $cell): bool => $cell !== '') !== []) {
                $perArticle[Str::lower($line['values']['code'] ?? '')][] = $line;
            }
        }
        $links = $this->links(array_values(array_map(static fn (array $article): string => $article['id'], array_intersect_key($existing, $perArticle))));
        $plans = [];
        foreach ($perArticle as $key => $own) {
            $key = (string) $key;
            $article = $existing[$key] ?? null;
            $problem = match (true) {
                $key === '' => 'import_code_missing',
                $article === null && ! array_key_exists($key, $costPrices) => 'import_supplier_article',
                $article !== null && $article['group'] => 'import_supplier_group',
                default => null,
            };
            $plans[$key] = $problem !== null
                ? ['line' => $own[0]['line'], 'problems' => array_map(fn (array $line): string => self::at($line['line'], ArticleText::get($problem)), $own), 'changes' => [], 'writes' => []]
                : $this->planArticle($own, $article === null ? [] : ($links[$article['id']] ?? []), $costPrices[$key] ?? $article['cost_price_cents'] ?? null);
        }

        return $plans;
    }

    /**
     * Call inside the caller's transaction.
     *
     * @param  array<string, array<string, bool|int|string|null>>  $writes  the changed fields by supplier id
     */
    public function write(string $articleId, array $writes): void
    {
        // Another supplier becomes the preferred one: the old one goes first, there can be only one.
        uasort($writes, static fn (array $left, array $right): int => (int) ($left['preferred'] ?? false) <=> (int) ($right['preferred'] ?? false));
        foreach ($writes as $supplierId => $values) {
            $link = ArticleSupplier::query()->where('article_id', $articleId)->where('supplier_id', $supplierId)->first() ?? new ArticleSupplier;
            $link->forceFill(['article_id' => $articleId, 'supplier_id' => $supplierId, ...$values])->save();
        }
    }

    /**
     * @param  list<array{line: int, values: array<string, string>}>  $lines
     * @param  list<Link>  $links
     * @return SupplierPlan
     */
    private function planArticle(array $lines, array $links, ?int $costPrice): array
    {
        $problems = [];
        $seen = [];
        $chosen = null;
        $before = array_column($links, null, 'supplier_id');
        $after = $before;
        foreach ($lines as $line) {
            $wrong = [];
            $values = $line['values'];
            $supplier = $this->supplier($values['supplier'] ?? '', $links, $wrong);
            if ($supplier !== null && isset($seen[$supplier['id']])) {
                $wrong[] = ArticleText::get('import_supplier_double', ['line' => $seen[$supplier['id']]]);
            }
            $sent = $this->parse($values, $wrong);
            if ($wrong !== [] || $supplier === null) {
                array_push($problems, ...array_map(static fn (string $message): string => self::at($line['line'], $message), $wrong));

                continue;
            }
            $seen[$supplier['id']] = $line['line'];
            if (($sent['preferred'] ?? false) === true) {
                if ($chosen !== null) {
                    $problems[] = self::at($line['line'], ArticleText::get('preferred_once'));
                }
                $chosen = $supplier['id'];
            }
            $after[$supplier['id']] = [
                ...($before[$supplier['id']] ?? ['supplier_id' => $supplier['id'], 'name' => $supplier['name'], 'supplier_sku' => '', 'cost_price_cents' => $costPrice, 'order_qty' => 1, 'lead_days' => null, 'lead_days_min' => null, 'preferred' => false]),
                ...$sent,
            ];
        }
        if (count($after) > self::MAX_SUPPLIERS) {
            $problems[] = self::at($lines[0]['line'], ArticleText::get('import_supplier_many', ['max' => self::MAX_SUPPLIERS]));
        }
        // An article without suppliers gets its first one as the preferred one.
        if ($chosen === null && $before === []) {
            $chosen = array_key_first($after);
        }
        if ($chosen !== null) {
            foreach ($after as $id => $link) {
                $after[$id]['preferred'] = $id === $chosen;
            }
        }

        return ['line' => $lines[0]['line'], 'problems' => $problems, ...($problems === [] ? $this->differences($before, $after) : ['changes' => [], 'writes' => []])];
    }

    /**
     * @param  array<string, Link>  $before
     * @param  array<string, Link>  $after
     * @return array{changes: list<array{field: string, label: string, from: string, to: string}>, writes: array<string, array<string, bool|int|string|null>>}
     */
    private function differences(array $before, array $after): array
    {
        $changes = [];
        $writes = [];
        foreach ($after as $id => $link) {
            $old = $before[$id] ?? null;
            $changed = $old === null ? $link : array_filter($link, static fn (mixed $value, string $field): bool => $value !== $old[$field], ARRAY_FILTER_USE_BOTH);
            unset($changed['name'], $changed['supplier_id']);
            if ($changed === []) {
                continue;
            }
            $writes[$id] = $changed;
            if ($old === null) {
                $changes[] = ['field' => 'supplier', 'label' => self::NAME, 'from' => '', 'to' => $link['name'].' erbij'.($link['preferred'] ? ' (voorkeur)' : '')];
            }
            $was = $old === null ? [] : self::shown($old);
            foreach (self::shown($link) as $label => $text) {
                if ($text !== ($was[$label] ?? '') && ($old !== null || $label !== 'Voorkeur')) {
                    $changes[] = ['field' => $label === 'Inkoopprijs' ? 'cost_price' : 'supplier', 'label' => $link['name'].', '.$label, 'from' => $was[$label] ?? '', 'to' => $text];
                }
            }
        }

        return ['changes' => $changes, 'writes' => $writes];
    }

    /**
     * @param  Link  $link
     * @return array<string, string>
     */
    private static function shown(array $link): array
    {
        return [
            'Leverancierscode' => $link['supplier_sku'],
            'Inkoopprijs' => $link['cost_price_cents'] === null ? '' : number_format($link['cost_price_cents'] / 100, 2, ',', ''),
            'Bestellen per inkoop' => (string) $link['order_qty'],
            'Levertijd' => self::leadText($link['lead_days_min'], $link['lead_days']),
            'Voorkeur' => $link['preferred'] ? 'ja' : 'nee',
        ];
    }

    /**
     * A supplier the article already has wins, also an archived one; otherwise an active supplier with that name.
     *
     * @param  list<Link>  $links
     * @param  list<string>  $wrong
     * @return array{id: string, name: string}|null
     */
    private function supplier(string $name, array $links, array &$wrong): ?array
    {
        if ($name === '') {
            $wrong[] = ArticleText::get('import_supplier_missing');

            return null;
        }
        $key = Str::lower($name);
        $own = array_values(array_filter($links, static fn (array $link): bool => Str::lower(trim($link['name'])) === $key));
        if ($own !== []) {
            return ['id' => $own[0]['supplier_id'], 'name' => $own[0]['name']];
        }
        $found = array_values(array_filter($this->choices, static fn (array $choice): bool => ! $choice['archived'] && Str::lower(trim($choice['name'])) === $key));
        if ($found === []) {
            $wrong[] = ArticleText::get('import_supplier_unknown', ['value' => $name]);

            return null;
        }

        return ['id' => $found[0]['id'], 'name' => $found[0]['name']];
    }

    /**
     * The filled cells as fields of a supplier line.
     *
     * @param  array<string, string>  $values
     * @param  list<string>  $wrong
     * @return array{supplier_sku?: string, cost_price_cents?: int, order_qty?: int, lead_days?: int, lead_days_min?: int, preferred?: bool}
     */
    private function parse(array $values, array &$wrong): array
    {
        $sent = [];
        $sku = $values['sku'] ?? '';
        if (mb_strlen($sku) > 60) {
            $wrong[] = ArticleText::get('import_supplier_code_long');
        } elseif ($sku !== '') {
            $sent['supplier_sku'] = $sku;
        }
        $price = $values['cost_price'] ?? '';
        if ($price !== '') {
            $cents = ArticleImport::cents($price);
            $cents === null || $cents > 10_000_000_000 ? $wrong[] = ArticleText::get('import_number_invalid', ['column' => 'Inkoopprijs', 'value' => $price]) : $sent['cost_price_cents'] = $cents;
        }
        $order = $values['order_qty'] ?? '';
        if ($order !== '') {
            $quantity = preg_match('/^\d{1,6}$/', $order) === 1 ? (int) $order : 0;
            $quantity < 1 || $quantity > 100_000 ? $wrong[] = ArticleText::get('import_order_qty', ['column' => 'Bestellen per inkoop', 'value' => $order, 'max' => 100000]) : $sent['order_qty'] = $quantity;
        }
        $lead = $values['lead_days'] ?? '';
        if ($lead !== '') {
            $fits = preg_match('/^(\d{1,3})(?:\s*(?:[-–—]|tot|t\/m)\s*(\d{1,3}))?(?:\s*dagen)?$/iu', $lead, $match) === 1;
            $min = (int) ($match[1] ?? 0);
            $max = ($match[2] ?? '') === '' ? $min : (int) $match[2];
            if (! $fits || $min > $max || $max > 365) {
                // Excel makes a date of "3-5": that arrives here as a large number.
                $wrong[] = ArticleText::get('import_lead_days', ['value' => $lead]);
            } else {
                $sent['lead_days'] = $max;
                $sent['lead_days_min'] = $min;
            }
        }
        $preferred = Str::lower($values['preferred'] ?? '');
        if ($preferred !== '') {
            in_array($preferred, ['ja', 'nee'], true) ? $sent['preferred'] = $preferred === 'ja' : $wrong[] = ArticleText::get('import_number_invalid', ['column' => 'Voorkeur', 'value' => $preferred]);
        }

        return $sent;
    }

    private static function leadText(?int $min, ?int $max): string
    {
        return $max === null ? '' : ($min !== null && $min < $max ? $min.' tot '.$max : (string) $max);
    }

    private static function at(int $line, string $message): string
    {
        return self::NAME.' regel '.$line.': '.$message;
    }

    /**
     * @param  list<string>  $articleIds
     * @return array<string, list<Link>>
     */
    private function links(array $articleIds): array
    {
        $names = array_column($this->choices, 'name', 'id');
        $links = [];
        foreach (array_chunk($articleIds, 1000) as $chunk) {
            $query = ArticleSupplier::query()->whereIn('article_id', $chunk)->orderByDesc('preferred')->orderBy('created_at')->orderBy('id');
            foreach ($query->get(['article_id', 'supplier_id', 'supplier_sku', 'cost_price_cents', 'order_qty', 'lead_days', 'lead_days_min', 'preferred']) as $link) {
                $links[$link->article_id][] = [
                    'supplier_id' => $link->supplier_id, 'name' => $names[$link->supplier_id] ?? '', 'supplier_sku' => $link->supplier_sku, 'cost_price_cents' => $link->cost_price_cents,
                    'order_qty' => $link->order_qty, 'lead_days' => $link->lead_days, 'lead_days_min' => $link->lead_days_min, 'preferred' => $link->preferred,
                ];
            }
        }

        return $links;
    }
}
