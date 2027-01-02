<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\Media\ArticleMedia;
use App\Domains\Articles\PumpCurves\PumpCurves;
use App\Domains\Articles\RelatedForShop;
use App\Domains\Articles\Specifications\SpecShopFeed;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\Orders\PaymentGateway;
use App\Domains\Webshop\Orders\WebOrder;
use App\Support\Money;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * The whole webshop catalogue for the server-rendered shop (ADR 0015, ADR 0045): every published article with its
 * private and business price, wholesale terms, packagings, free stock and delivery terms (ADR 0093), the article groups they belong to and the
 * categories. The shop keeps it in a short cache and lays out pages and menus itself; it computes no prices.
 * A fixed number of queries, whatever the size of the catalogue.
 *
 * @phpstan-import-type CategoryRow from ArticleDirectory
 */
final class CatalogueFeed
{
    /** "Best verkocht" looks this many days back. */
    private const int SALES_DAYS = 180;

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly ShopPricer $pricer,
        private readonly StockAvailability $stock,
        private readonly ArticleMedia $media,
        private readonly DeliveryTerms $delivery,
        private readonly ShippingSettings $shipping,
        private readonly SeoSettings $seo,
        private readonly RelatedForShop $related,
        private readonly Modules $modules,
        private readonly PaymentOptions $paymentOptions,
        private readonly PaymentGateway $payments,
        private readonly SpecShopFeed $specs,
        private readonly PumpCurves $pumpCurves,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * The shipping settings (ADR 0123) come along, so the shop computes the shipping costs with the values from Beheer, and
     * whether search engines may index the shop, and whether online payment works (switched on in Beheer, a Mollie key and
     * a web address): without it the shop offers only "op rekening" and no ordering as a guest (TAK-0120).
     *
     * @return array{generated_at: string, categories: list<CategoryRow>, groups: list<array<string, mixed>>, articles: list<array<string, mixed>>, shipping: array<string, mixed>, seo: array{indexing: bool}, payments: array{online: bool}, specs: array{attributes: list<array<string, mixed>>, filters: object}, sales: array<string, int>}
     */
    public function build(?string $today = null): array
    {
        $today ??= Promo::today();
        $rows = $this->pricer->published($this->articles->orderable());
        $ids = array_map(fn (array $row): string => $row['article']['id'], $rows);
        $categories = $this->articles->categories();
        $stock = $this->stock->available($ids);
        $groupIds = array_values(array_unique(array_filter(array_map(fn (array $row): ?string => $row['article']['group_id'], $rows), 'is_string')));
        $groups = $this->articles->groups($groupIds);
        $aliases = $this->articles->aliases([...$ids, ...$groupIds]);
        // Search keywords of the articles and of their groups (TAK-0039): the shop search reads them like old numbers, a
        // sub-article is found through the keywords of its group, and no page shows them. A group also has its own brand and
        // texts for search engines (Melding: TAK-0462).
        $groupTerms = ShopArticleTerms::query()->select(['article_id', 'keywords', 'brand', 'seo_title', 'seo_description'])->whereIn('article_id', $groupIds)->get()->keyBy('article_id');
        // Pictures (their hashes: the shop fetches the bytes once per hash) and public PDFs (ADR 0060).
        // An archived main product shows nothing in the shop, so its sub-articles then keep their own copy of a PDF.
        $groupOf = array_map(static fn (array $row): ?string => isset($groups[$row['article']['group_id'] ?? '']) ? $row['article']['group_id'] : null, $rows);
        $media = $this->media->shopMedia([...$ids, ...$groupIds], array_combine($ids, $groupOf));
        // Delivery methods and lead time facts per article (ADR 0093); the shop computes the indicative lead time.
        $delivery = $this->delivery->forArticles($ids);
        $displays = $this->articles->stockDisplays($ids);
        // "Past bij" and "Vaak samen besteld" (module gerelateerde-artikelen): empty when the module is off.
        // A main product (artikelgroep) counts as published when one of its sub-articles is: a link to it stays, and its own
        // product page gets the lists too (TAK-0169).
        $published = array_fill_keys([...$ids, ...$groupIds], true);
        $relatedIds = [...$ids, ...$groupIds];
        $isRelatedOn = $this->modules->isOn('gerelateerde-artikelen');
        $manual = $isRelatedOn ? $this->related->manual($relatedIds, $published) : [];
        $together = $isRelatedOn ? $this->related->together($ids, $published) : [];
        // Shown on the product page of this article: the articles that list it as "Past bij" (TAK-0134).
        $fittedBy = $isRelatedOn ? $this->related->fittedBy($relatedIds, $published) : [];
        // Structured specifications (TAK-0160) for the table on the product page, and their values and filter settings for
        // the filters on category and search pages (TAK-0162).
        $specs = $this->specs->build(
            array_map(static fn (array $row): array => [
                'id' => $row['article']['id'], 'group_id' => isset($groups[$row['article']['group_id'] ?? '']) ? $row['article']['group_id'] : null,
                'category_id' => $row['article']['category_id'], 'specifications' => $row['article']['specifications'],
            ], $rows),
            array_map(static fn (array $group): ?string => $group['category_id'], $groups),
        );
        // Measuring points of pumps, only in a category with the switch on (Melding: TAK-0637).
        $specCategories = [];
        foreach ($rows as ['article' => $article]) {
            $specCategories[$article['id']] = ($groups[$article['group_id'] ?? '']['category_id'] ?? null) ?? $article['category_id'];
        }
        $pumpCurves = $this->pumpCurves->forShop($specCategories);
        $rowById = [];
        foreach ($rows as $row) {
            $rowById[$row['article']['id']] = $row;
        }
        // The price of one packaging as a guest and as a business customer without wholesale terms sees it (ADR 0060):
        // the shop shows these on product and list pages and computes no prices itself.
        $business = Buyer::fromProfile(['group' => Buyer::BUSINESS, 'wholesale' => false, 'wholesale_discount_bp' => 0]);
        $packagings = [];
        foreach ($this->articles->packagings($ids) as $packaging) {
            $row = $rowById[$packaging['article_id']];
            $packagings[$packaging['article_id']][] = [
                'code' => $packaging['code'], 'name' => $packaging['name'], 'factor' => $packaging['factor'], 'audience' => $packaging['audience'],
                'ean' => $packaging['ean'], 'sale_price_cents' => $packaging['sale_price_cents'], 'business_price_cents' => $packaging['business_price_cents'],
                'price' => $this->pricer->packagingPrice($row['article'], $row['terms'], $packaging, Buyer::guest(), $today),
                'business' => $this->pricer->packagingPrice($row['article'], $row['terms'], $packaging, $business, $today),
            ];
        }

        $articles = [];
        foreach ($rows as ['article' => $article, 'terms' => $terms]) {
            $promo = $terms->promo();
            $applied = Promo::apply($article['sale_price_cents'], $promo, $today);
            $wholesale = $terms->wholesale();
            $available = $article['stock_managed'] && isset($stock[$article['id']]) ? max(0, $stock[$article['id']]) : null;
            $articles[] = [
                'id' => $article['id'],
                'code' => $article['code'],
                'name' => $article['name'],
                'unit' => $article['unit'],
                'ean' => $article['ean'],
                'group_id' => isset($groups[$article['group_id'] ?? '']) ? $article['group_id'] : null,
                'sub_values' => (object) $article['sub_values'],
                // Order of this sub-article in its main product as set in Artikelen (0 = not set): the shop lists the variants in it (TAK-0167).
                'sub_sort' => $article['sub_sort'],
                'category_id' => $article['category_id'],
                // Without an own category: the shop category names from the old app, for display only (TAK-0005).
                'legacy_category_names' => $article['category_id'] === null ? ($terms->legacy_category_names ?? []) : [],
                'vat_rate' => $article['vat_rate'],
                'weight_grams' => $article['weight_grams'],
                'unit_content' => $article['unit_content'],
                'description' => $article['description'],
                // Optional shop fields of the article (empty = the shop builds them itself).
                'brand' => $terms->brand,
                'seo_title' => $terms->seo_title,
                'seo_description' => $terms->seo_description,
                'specifications' => $specs['rows'][$article['id']] ?? $article['specifications'],
                'spec_values' => (object) ($specs['values'][$article['id']] ?? []),
                // The category whose filter settings apply: the article's own, for a sub-article its artikelgroep's.
                'spec_category_id' => $specCategories[$article['id']],
                ...(isset($pumpCurves[$article['id']]) ? ['pump_curve' => $pumpCurves[$article['id']]] : []),
                'aliases' => [...($aliases[$article['id']] ?? []), ...self::keywordList($terms->keywords)],
                // The main picture and all pictures, the main one first (Melding: TAK-0634).
                'image' => $media[$article['id']]['images'][0] ?? null,
                'images' => $media[$article['id']]['images'] ?? [],
                'documents' => $media[$article['id']]['documents'] ?? [],
                'related' => $manual[$article['id']] ?? [],
                'bought_together' => $together[$article['id']] ?? [],
                'fitted_by' => $fittedBy[$article['id']] ?? [],
                // Private price; only a lowering is shown as an offer, a raise is invisible.
                'price' => [
                    'excl_cents' => $applied['price'],
                    'incl_cents' => Money::incl($applied['price'], $article['vat_rate']),
                    'regular_incl_cents' => $applied['lowered'] ? Money::incl($article['sale_price_cents'], $article['vat_rate']) : null,
                    'regular_excl_cents' => $applied['lowered'] ? $article['sale_price_cents'] : null,
                    'promo_percent' => $applied['lowered'] ? $applied['percent'] : null,
                    'promo_until' => $applied['lowered'] ? $promo?->until : null,
                ],
                'business' => ShopPricer::businessPrice($article, $promo, $today),
                'wholesale' => ['pack_size' => $wholesale->packSize, 'minimum' => $wholesale->minimum(), 'tiers' => $wholesale->tiers],
                'packagings' => $packagings[$article['id']] ?? [],
                'stock' => ['managed' => $article['stock_managed'], 'available' => $available, 'display' => $displays[$article['id']]['display'] ?? 'auto', 'display_days' => $displays[$article['id']]['days'] ?? null, 'display_days_min' => $displays[$article['id']]['days_min'] ?? null],
                'delivery' => $delivery[$article['id']] ?? ['rules' => [], 'lead_days' => null, 'supplier_lead_days' => null, 'expected_on' => null],
            ];
        }

        $groupRows = [];
        foreach ($groups as $group) {
            $ownTerms = $groupTerms->get($group['id']);
            $groupRows[] = [...$group, 'brand' => $ownTerms?->brand, 'seo_title' => $ownTerms?->seo_title, 'seo_description' => $ownTerms?->seo_description, 'aliases' => [...($aliases[$group['id']] ?? []), ...self::keywordList($ownTerms?->keywords)], 'image' => $media[$group['id']]['images'][0] ?? null, 'images' => $media[$group['id']]['images'] ?? [], 'documents' => $media[$group['id']]['documents'] ?? [], 'related' => $manual[$group['id']] ?? [], 'fitted_by' => $fittedBy[$group['id']] ?? []];
        }

        return [
            'generated_at' => now()->toIso8601ZuluString(),
            'categories' => array_values($categories),
            'groups' => $groupRows,
            'articles' => $articles,
            'shipping' => $this->shipping->config(),
            'seo' => ['indexing' => $this->seo->indexing()],
            'payments' => ['online' => $this->paymentOptions->onlineOn() && $this->payments->available()],
            'specs' => ['attributes' => $specs['attributes'], 'filters' => (object) $specs['filters']],
            'sales' => $this->sales(),
        ];
    }

    /**
     * In how many orders of the last months each article was, for "Best verkocht" on the start page (Melding: TAK-0546). Orders
     * and not pieces: else one roll of hose sold by the metre beats every pump.
     *
     * @return array<string, int> By article id.
     */
    private function sales(): array
    {
        $sales = [];
        $rows = DB::table('web_order_lines as line')->join('web_orders as orders', 'orders.id', '=', 'line.web_order_id')
            ->where('line.tenant_id', $this->tenancy->id())->where('orders.tenant_id', $this->tenancy->id())
            ->where('orders.status', '<>', WebOrder::CANCELLED)->where('orders.created_at', '>=', now()->subDays(self::SALES_DAYS))
            ->whereNotNull('line.article_id')->groupBy('line.article_id')
            ->selectRaw('line.article_id as article, count(distinct line.web_order_id) as orders')->get();
        foreach ($rows as $row) {
            if (is_string($row->article) && is_numeric($row->orders)) {
                $sales[$row->article] = (int) $row->orders;
            }
        }

        return $sales;
    }

    /**
     * The comma separated keywords as a list of search names.
     *
     * @return list<string>
     */
    private static function keywordList(?string $keywords): array
    {
        if ($keywords === null) {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode(',', $keywords)), static fn (string $word): bool => $word !== ''));
    }
}
