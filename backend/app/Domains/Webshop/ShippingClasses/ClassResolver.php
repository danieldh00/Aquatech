<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Domains\Articles\ShippingSpecs;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * Which shipping class applies (Melding: TAK-0080, ADR 0152). The class of an article is its own class, else that of
 * its article group, else the default of its category or a category above it. The class of a line is the heaviest of
 * the packaging class (if the line is in a packaging with a class of its own), the article class and the quantity
 * switch (the total quantity of that article over all lines, in base units, from the switch quantity on). A
 * sub-article without its own quantity switch uses the one of its article group.
 *
 * Automatic (TAK-0153, the default): an article or packaging without a class chosen by hand gets the first class whose
 * limits its weight and measures fit (AutoClass). A sub-article without data uses its article group's. Without
 * weight or measures the article falls back to its article group or category and is flagged; a packaging without
 * data then simply follows the article. The class is worked out when asked, so a changed limit, order or measure
 * counts at once.
 *
 * @phpstan-import-type ClassRow from ShippingClasses
 * @phpstan-import-type Unit from AutoClass
 *
 * @phpstan-type Source array{class_id: string|null, source: string, source_name: string|null, reason: string, flagged: bool}
 * @phpstan-type ArticleRow array{id: string, name: string, group_id: string|null, category_id: string|null, shipping_class_id: string|null, shipping_class_auto: bool, shipping_switch_qty: int|null, shipping_switch_class_id: string|null, packaging_classes: array<string, string>, units: array<string, Unit>}
 * @phpstan-type Line array{article_id: string, base_qty: int, packaging_code: string|null}
 */
final class ClassResolver
{
    /** Where an article class comes from. */
    public const string FROM_ARTICLE = 'artikel';

    public const string FROM_GROUP = 'artikelgroep';

    public const string FROM_CATEGORY = 'categorie';

    public const string FROM_NONE = 'geen';

    public const string FROM_AUTO = 'automatisch';

    /** In the packaging map: this packaging follows the article (no own class, no automatic class). */
    public const string PACKAGING_FOLLOWS = 'volgt';

    /** @var array<string, array{parent_id: string|null, shipping_class_id: string|null, name: string}>|null */
    private ?array $categories = null;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The class of every line (null when nothing gives it a class), in the order of the lines.
     *
     * @param  list<Line>  $lines
     * @param  list<ClassRow>  $classes
     * @return list<ClassRow|null>
     */
    public function forLines(array $lines, array $classes): array
    {
        if ($lines === [] || $classes === []) {
            return array_fill(0, count($lines), null);
        }
        $byId = array_column($classes, null, 'id');
        $articles = $this->articles(array_column($lines, 'article_id'));
        $totals = [];
        foreach ($lines as $line) {
            $totals[$line['article_id']] = ($totals[$line['article_id']] ?? 0) + $line['base_qty'];
        }
        $result = [];
        foreach ($lines as $line) {
            $article = $articles[$line['article_id']] ?? null;
            if ($article === null) {
                $result[] = null;

                continue;
            }
            $group = $article['group_id'] !== null ? ($articles[$article['group_id']] ?? null) : null;
            $candidates = [$this->articleSource($article, $group, $classes)['class_id']];
            if ($line['packaging_code'] !== null) {
                $candidates[] = $this->packagingSource($article, $line['packaging_code'], $classes)['class_id'];
            }
            [$switchQty, $switchClass] = $article['shipping_switch_qty'] !== null
                ? [$article['shipping_switch_qty'], $article['shipping_switch_class_id']]
                : [$group['shipping_switch_qty'] ?? null, $group['shipping_switch_class_id'] ?? null];
            if ($switchQty !== null && $totals[$line['article_id']] >= $switchQty) {
                $candidates[] = $switchClass;
            }
            $result[] = self::heaviest(array_map(static fn (?string $id): ?array => $id === null ? null : ($byId[$id] ?? null), $candidates));
        }

        return $result;
    }

    /**
     * Where the class of one article comes from, for the article screen ("Nu geldt: ... (van categorie ...)").
     *
     * @param  list<ClassRow>  $classes
     * @return Source
     */
    public function sourceOf(string $articleId, array $classes): array
    {
        $articles = $this->articles([$articleId]);
        $article = $articles[$articleId] ?? null;
        if ($article === null) {
            return self::none('');
        }

        return $this->articleSource($article, $article['group_id'] !== null ? ($articles[$article['group_id']] ?? null) : null, $classes);
    }

    /**
     * Per unit of an article (null = base unit, else the packaging code) the data the class is worked out from and the
     * class that applies, for the article screen.
     *
     * @param  list<string>  $packagingCodes
     * @param  list<ClassRow>  $classes
     * @return array<string, array{unit: Unit|null, girth_mm: int|null, applies: Source}> '' = base unit
     */
    public function unitsOf(string $articleId, array $packagingCodes, array $classes): array
    {
        $articles = $this->articles([$articleId]);
        $article = $articles[$articleId] ?? null;
        if ($article === null) {
            return [];
        }
        $group = $article['group_id'] !== null ? ($articles[$article['group_id']] ?? null) : null;
        $base = $this->baseUnit($article, $group);
        $units = ['' => ['unit' => $base, 'girth_mm' => AutoClass::girthOf($base), 'applies' => $this->articleSource($article, $group, $classes)]];
        foreach ($packagingCodes as $code) {
            $unit = $article['units'][strtoupper($code)] ?? null;
            $units[$code] = ['unit' => $unit, 'girth_mm' => AutoClass::girthOf($unit), 'applies' => $this->packagingSource($article, $code, $classes)];
        }

        return $units;
    }

    /**
     * The heaviest class (highest order) of the candidates, or null when none has a class.
     *
     * @param  list<ClassRow|null>  $candidates
     * @return ClassRow|null
     */
    public static function heaviest(array $candidates): ?array
    {
        $best = null;
        foreach ($candidates as $candidate) {
            if ($candidate !== null && ($best === null || $candidate['sort'] > $best['sort'])) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * The class of an article: chosen by hand; else automatic from its weight and measures (unless the article follows
     * its group or category, or its article group has a class chosen by hand); else its article group, then its
     * category chain (the article's category, or the group's when the article has none).
     *
     * @param  ArticleRow  $article
     * @param  ArticleRow|null  $group
     * @param  list<ClassRow>  $classes
     * @return Source
     */
    private function articleSource(array $article, ?array $group, array $classes): array
    {
        if ($article['shipping_class_id'] !== null) {
            return ['class_id' => $article['shipping_class_id'], 'source' => self::FROM_ARTICLE, 'source_name' => null, 'reason' => 'handmatig gekozen', 'flagged' => false];
        }
        $missing = false;
        if ($article['shipping_class_auto'] && ($group === null || $group['shipping_class_id'] === null) && AutoClass::active($classes)) {
            $measured = AutoClass::measure($this->baseUnit($article, $group));
            if ($measured !== null) {
                $pick = AutoClass::pick($measured, $classes);

                return ['class_id' => $pick['class_id'], 'source' => self::FROM_AUTO, 'source_name' => null, 'reason' => $pick['reason'], 'flagged' => $pick['flagged']];
            }
            $missing = true;
        }
        $fallback = $this->followed($article, $group);
        if ($missing) {
            $fallback['reason'] .= ' (maten of gewicht ontbreken)';
            $fallback['flagged'] = true;
        }

        return $fallback;
    }

    /**
     * The class of a packaging: chosen by hand, following the article (null, the article class counts), or automatic
     * from the packaging's own data (null when it has none: then the article class counts as well).
     *
     * @param  ArticleRow  $article
     * @param  list<ClassRow>  $classes
     * @return Source
     */
    private function packagingSource(array $article, string $code, array $classes): array
    {
        $chosen = $article['packaging_classes'][$code] ?? null;
        if ($chosen === self::PACKAGING_FOLLOWS) {
            return self::none('volgt artikel');
        }
        if ($chosen !== null) {
            return ['class_id' => $chosen, 'source' => self::FROM_ARTICLE, 'source_name' => null, 'reason' => 'handmatig gekozen', 'flagged' => false];
        }
        if (! AutoClass::active($classes)) {
            return self::none('volgt artikel');
        }
        $measured = AutoClass::measure($article['units'][strtoupper($code)] ?? null);
        if ($measured === null) {
            return [...self::none('volgt artikel (maten of gewicht ontbreken)'), 'flagged' => true];
        }
        $pick = AutoClass::pick($measured, $classes);

        return ['class_id' => $pick['class_id'], 'source' => self::FROM_AUTO, 'source_name' => null, 'reason' => $pick['reason'], 'flagged' => $pick['flagged']];
    }

    /**
     * The class an article follows when nothing is chosen for it: its article group, then its category chain.
     *
     * @param  ArticleRow  $article
     * @param  ArticleRow|null  $group
     * @return Source
     */
    private function followed(array $article, ?array $group): array
    {
        if ($group !== null && $group['shipping_class_id'] !== null) {
            return ['class_id' => $group['shipping_class_id'], 'source' => self::FROM_GROUP, 'source_name' => $group['name'], 'reason' => 'van artikelgroep '.$group['name'], 'flagged' => false];
        }
        $categories = $this->categories();
        $categoryId = $article['category_id'] ?? $group['category_id'] ?? null;
        for ($depth = 0; $categoryId !== null && $depth < 5; $depth++) {
            $category = $categories[$categoryId] ?? null;
            if ($category === null) {
                break;
            }
            if ($category['shipping_class_id'] !== null) {
                return ['class_id' => $category['shipping_class_id'], 'source' => self::FROM_CATEGORY, 'source_name' => $category['name'], 'reason' => 'van categorie '.$category['name'], 'flagged' => false];
            }
            $categoryId = $category['parent_id'];
        }

        return self::none('geen klasse');
    }

    /**
     * The base unit of an article for the automatic class: its own data, else its article group's (with the article's
     * own weight when it has one), as ShippingSpecs::resolve does.
     *
     * @param  ArticleRow  $article
     * @param  ArticleRow|null  $group
     * @return Unit|null
     */
    private function baseUnit(array $article, ?array $group): ?array
    {
        $own = $article['units'][''] ?? null;
        if ($own !== null && ($own['length_mm'] !== null || $own['outer_diameter_mm'] !== null)) {
            return $own;
        }
        $fromGroup = $group['units'][''] ?? null;
        if ($fromGroup !== null) {
            return [...$fromGroup, 'weight_grams' => $own['weight_grams'] ?? $fromGroup['weight_grams']];
        }

        return $own;
    }

    /**
     * No class, with the reason.
     *
     * @return Source
     */
    private static function none(string $reason): array
    {
        return ['class_id' => null, 'source' => self::FROM_NONE, 'source_name' => null, 'reason' => $reason, 'flagged' => false];
    }

    /**
     * The articles and their article groups, by id.
     *
     * @param  list<string>  $ids
     * @return array<string, ArticleRow>
     */
    private function articles(array $ids): array
    {
        $rows = $this->fetch(array_values(array_unique($ids)));
        $groupIds = array_values(array_diff(array_filter(array_column($rows, 'group_id')), array_keys($rows)));

        return $groupIds === [] ? $rows : $rows + $this->fetch($groupIds);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, ArticleRow>
     */
    private function fetch(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = [];
        $found = DB::table('articles')
            ->where('tenant_id', $this->tenancy->id())
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'group_id', 'category_id', 'shipping_class_id', 'shipping_class_auto', 'shipping_switch_qty', 'shipping_switch_class_id', 'shipping_packaging_classes', 'shipping_specs', 'weight_grams']);
        foreach ($found as $row) {
            /** @var object{id: string, name: string, group_id: string|null, category_id: string|null, shipping_class_id: string|null, shipping_class_auto: bool|int|string, shipping_switch_qty: int|string|null, shipping_switch_class_id: string|null, shipping_packaging_classes: string|null, shipping_specs: string|null, weight_grams: int|string|null} $row */
            $map = json_decode(is_string($row->shipping_packaging_classes) ? $row->shipping_packaging_classes : '{}', true);
            $rows[$row->id] = [
                'id' => $row->id,
                'name' => $row->name,
                'group_id' => $row->group_id,
                'category_id' => $row->category_id,
                'shipping_class_id' => $row->shipping_class_id,
                'shipping_class_auto' => in_array($row->shipping_class_auto, [true, 1, '1', 't', 'true'], true),
                'shipping_switch_qty' => $row->shipping_switch_qty === null ? null : (int) $row->shipping_switch_qty,
                'shipping_switch_class_id' => $row->shipping_switch_class_id,
                'packaging_classes' => self::packagingMap($map),
                'units' => self::unitsFrom($row->shipping_specs, $row->weight_grams === null ? null : (int) $row->weight_grams),
            ];
        }

        return $rows;
    }

    /**
     * The stored shipping data per unit ('' = base unit, else the packaging code in capitals); the base unit's weight is
     * the article weight, so a base unit with only a weight is still there.
     *
     * @return array<string, Unit>
     */
    private static function unitsFrom(?string $specs, ?int $weight): array
    {
        $units = [];
        foreach (ShippingSpecs::clean(json_decode($specs ?? '[]', true)) as $spec) {
            $units[$spec['packaging_code'] ?? ''] = $spec;
        }
        if (isset($units[''])) {
            $units['']['weight_grams'] = $weight;
        } elseif ($weight !== null) {
            $units[''] = ['shape' => ShippingSpecs::PIECE, 'length_mm' => null, 'width_mm' => null, 'height_mm' => null, 'outer_diameter_mm' => null, 'weight_grams' => $weight];
        }

        return $units;
    }

    /**
     * The packaging classes as code => class id; json_decode turns a numeric code into an integer key, so cast back.
     *
     * @return array<string, string>
     */
    public static function packagingMap(mixed $map): array
    {
        $clean = [];
        foreach (is_array($map) ? $map : [] as $code => $classId) {
            if (is_string($classId)) {
                $clean[(string) $code] = $classId;
            }
        }

        return $clean;
    }

    /**
     * Every category of the tenant with its parent and default class (a small table, read once).
     *
     * @return array<string, array{parent_id: string|null, shipping_class_id: string|null, name: string}>
     */
    private function categories(): array
    {
        if ($this->categories === null) {
            $this->categories = [];
            foreach (DB::table('item_categories')->where('tenant_id', $this->tenancy->id())->get(['id', 'parent_id', 'shipping_class_id', 'name']) as $row) {
                /** @var object{id: string, parent_id: string|null, shipping_class_id: string|null, name: string} $row */
                $this->categories[$row->id] = [
                    'parent_id' => $row->parent_id,
                    'shipping_class_id' => $row->shipping_class_id,
                    'name' => $row->name,
                ];
            }
        }

        return $this->categories;
    }
}
