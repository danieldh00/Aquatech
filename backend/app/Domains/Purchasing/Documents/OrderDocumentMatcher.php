<?php

namespace App\Domains\Purchasing\Documents;

use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\Ean;
use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\Quantity;
use App\Domains\Suppliers\SupplierDirectory;

/**
 * Checks what the AI read from a supplier document and links it to the organisation's data (TAK-0021). An article is
 * only linked by itself on an unambiguous code: the number of the supplier at that supplier, the article code, an old
 * number or the EAN. A line that only looks alike by description is a suggestion the user confirms; nothing is ever
 * booked here and no article is created.
 */
final class OrderDocumentMatcher
{
    public const int MAX_LINES = 200;

    public function __construct(private readonly PurchasePrices $articles, private readonly SupplierDirectory $suppliers) {}

    /**
     * @param  array<mixed>  $answer  the structured answer of the reader
     * @param  string|null  $supplierId  the known supplier (an invoice on an existing order); null = recognise it by name
     * @return array{kind: string, supplier_id: string|null, supplier_name: string, document_number: string, document_date: string|null, freight_cents: int|null, lines: list<array{description: string, supplier_sku: string, ean: string, quantity: string|null, unit: string, unit_cost_cents: int|null, discount_pct: string|null, article_id: string|null, article_code: string|null, article_name: string|null, article_unit: string|null, match: string, packs: list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null, quantity: string|null, unit_cost_cents: int|null}>}>}
     */
    public function match(array $answer, ?string $supplierId = null): array
    {
        $supplierName = self::text($answer['supplier_name'] ?? null, 120);
        $supplierId ??= $this->supplierId($supplierName);
        $all = $this->articles->allArticles();
        $ids = array_map('strval', array_keys($all));
        $links = $this->articles->supplierLinks($ids);
        $packs = $supplierId === null ? [] : $this->articles->supplierPacks($supplierId, $ids);
        $bySku = [];
        foreach ($links as $articleId => $articleLinks) {
            foreach ($articleLinks as $link) {
                if ($supplierId !== null && $link['supplier_sku'] !== '' && $link['supplier_id'] === $supplierId) {
                    $bySku[mb_strtolower($link['supplier_sku'])][$articleId] = true;
                }
            }
        }
        $byCode = [];
        $byEan = [];
        foreach ($all as $article) {
            if ($article['is_group'] || $article['archived']) {
                continue;
            }
            $byCode[mb_strtolower($article['code'])][$article['id']] = true;
            if ($article['ean'] !== null && $article['ean'] !== '') {
                $byEan[$article['ean']][$article['id']] = true;
            }
        }
        $byAlias = [];
        foreach (ArticleAlias::query()->select(['article_id', 'alias'])->get() as $alias) {
            $byAlias[mb_strtolower($alias->alias)][$alias->article_id] = true;
        }

        $lines = [];
        $rawLines = is_array($answer['lines'] ?? null) ? array_slice($answer['lines'], 0, self::MAX_LINES) : [];
        foreach ($rawLines as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $sku = self::text($raw['supplier_sku'] ?? null, 60);
            $ean = Ean::clean(self::text($raw['ean'] ?? null, 20)) ?? '';
            $description = self::text($raw['description'] ?? null, 200);
            $articleId = null;
            $match = 'none';
            foreach ([[$bySku, $sku], [$byCode, $sku], [$byAlias, $sku], [$byEan, $ean]] as [$index, $key]) {
                $found = $key === '' ? [] : array_keys($index[mb_strtolower($key)] ?? []);
                if (count($found) === 1) {
                    $articleId = (string) $found[0];
                    $match = 'sure';
                    break;
                }
            }
            if ($articleId === null && $description !== '') {
                $articleId = self::suggest($description, $all);
                $match = $articleId === null ? 'none' : 'suggestion';
            }
            $article = $articleId === null ? null : ($all[$articleId] ?? null);
            $quantity = self::quantity($raw['quantity'] ?? null);
            $unitCost = self::cost($raw['unit_price'] ?? null, $raw['discount_pct'] ?? null);
            $lines[] = [
                'description' => $description,
                'supplier_sku' => $sku,
                'ean' => $ean,
                'quantity' => $quantity,
                'unit' => self::text($raw['unit'] ?? null, 20),
                'unit_cost_cents' => $unitCost,
                'discount_pct' => is_numeric($raw['discount_pct'] ?? null) ? (string) round((float) $raw['discount_pct'], 2) : null,
                'article_id' => $article['id'] ?? null,
                'article_code' => $article['code'] ?? null,
                'article_name' => $article['name'] ?? null,
                'article_unit' => $article['unit'] ?? null,
                'match' => $article === null ? 'none' : $match,
                'packs' => $article === null ? [] : self::packs($packs[$article['id']] ?? [], $quantity, $unitCost),
            ];
        }
        $freight = $answer['freight_amount'] ?? null;
        $date = self::text($answer['document_date'] ?? null, 10);

        return [
            'kind' => in_array($answer['kind'] ?? null, ['orderbevestiging', 'proforma', 'pakbon', 'factuur'], true) ? (string) $answer['kind'] : 'overig',
            'supplier_id' => $supplierId,
            'supplier_name' => $supplierName,
            'document_number' => self::text($answer['document_number'] ?? null, 60),
            'document_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null,
            'freight_cents' => is_numeric($freight) && (float) $freight > 0 ? (int) round((float) $freight * 100) : null,
            'lines' => $lines,
        ];
    }

    /** The supplier whose name equals (or contains, or is contained in) the name on the document; only when it is one. */
    private function supplierId(string $name): ?string
    {
        if ($name === '') {
            return null;
        }
        $wanted = mb_strtolower($name);
        $exact = [];
        $loose = [];
        foreach ($this->suppliers->choices() as $supplier) {
            $have = mb_strtolower($supplier['name']);
            if ($have === $wanted) {
                $exact[] = $supplier['id'];
            } elseif (str_contains($wanted, $have) || str_contains($have, $wanted)) {
                $loose[] = $supplier['id'];
            }
        }

        return count($exact) === 1 ? $exact[0] : (count($exact) === 0 && count($loose) === 1 ? $loose[0] : null);
    }

    /**
     * An article whose name is equal to the description (ignoring case), if there is exactly one: a suggestion only.
     *
     * @param  array<string, array{id: string, code: string, name: string, unit: string, ean: string|null, is_group: bool, archived: bool, cost_price_cents: int|null, sale_price_cents: int|null, price_mode: string}>  $all
     */
    private static function suggest(string $description, array $all): ?string
    {
        $wanted = mb_strtolower($description);
        $found = [];
        foreach ($all as $article) {
            if (! $article['is_group'] && ! $article['archived'] && mb_strtolower($article['name']) === $wanted) {
                $found[] = $article['id'];
            }
        }

        return count($found) === 1 ? $found[0] : null;
    }

    private static function text(mixed $value, int $max): string
    {
        return is_string($value) ? mb_substr(trim($value), 0, $max) : '';
    }

    private static function quantity(mixed $value): ?string
    {
        return is_numeric($value) && (float) $value > 0 && (float) $value < 1000000000 ? rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.') : null;
    }

    /**
     * The packs of the supplier for a line, each with the quantity and price per piece when the document counts in that
     * pack (Melding: TAK-0532): "2 zak à € 11,00" of a bag of 10 is 20 pieces at € 1,10.
     *
     * @param  list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null}>  $packs
     * @return list<array{name: string, qty: int, supplier_sku: string, cost_price_cents: int|null, quantity: string|null, unit_cost_cents: int|null}>
     */
    private static function packs(array $packs, ?string $quantity, ?int $unitCost): array
    {
        return array_map(static fn (array $pack): array => [
            ...$pack,
            'quantity' => $quantity === null ? null : Quantity::format(Quantity::toUnits($quantity) * $pack['qty']),
            'unit_cost_cents' => $unitCost === null ? null : (int) round($unitCost / $pack['qty']),
        ], $packs);
    }

    /** Price per unit in cents after discount; null when there is no usable price. */
    private static function cost(mixed $price, mixed $discount): ?int
    {
        if (! is_numeric($price) || (float) $price < 0 || (float) $price > 1000000) {
            return null;
        }
        $factor = is_numeric($discount) && (float) $discount > 0 && (float) $discount <= 100 ? 1 - (float) $discount / 100 : 1.0;

        return (int) round((float) $price * $factor * 100);
    }
}
