<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The view models of the pages from Beheer (Melding: TAK-0183): /over-ons/, /pagina/<slug>/, /kennisbank/... and
 * /advies/.... A port of hub/backend/src/webshop/storefront-vue-cms-model.js. Paths of images and links are root-less;
 * the Vue page adds its relative root.
 *
 * @phpstan-import-type Flags from ShopPageState
 * @phpstan-import-type Content from ShopPublicContent
 *
 * @phpstan-type Input array{content: Content, shop: Flags, groups: list<array<string, mixed>>, catalogue: array<string, mixed>, plannerOn: bool, version: string, today: string}
 */
final class CmsPageModel
{
    /**
     * A fixed page from Beheer at /pagina/<slug>/, or the own Over ons page (contentPageModel).
     *
     * @param  array<string, mixed>  $page  The page.
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function content(array $page, array $input): array
    {
        $blocks = ShopKnowledge::blocksOf($page);
        if (($page['slug'] ?? null) === ShopPolicyPage::SLUG) {
            $blocks = ShopPolicyPage::withAnchors($blocks);
        }
        $models = self::blockModels($blocks, $input);
        $faq = ShopKnowledge::faqJsonLd(ShopKnowledge::faqEntriesOfPage($page, $blocks));
        $isAbout = ($page['slug'] ?? null) === 'over-ons';
        $title = JsValue::string($page['title'] ?? null);
        $description = JsValue::text($page['description'] ?? null);

        return [
            ...self::base($input, $isAbout ? '../' : '../../', self::titleOf($page['seoTitle'] ?? null, $title.' – '.ShopLayout::SHOP_NAME), $description !== '' ? $description : $title.' bij '.ShopLayout::SHOP_NAME.'.', $isAbout ? 'over-ons/' : 'pagina/'.JsValue::string($page['slug'] ?? null).'/', $faq !== null ? [$faq] : [], self::cardCount($models)),
            'page' => ['kind' => $isAbout ? 'about-own' : 'content', 'title' => $page['title'] ?? null, 'blocks' => $models, 'facts' => $isAbout ? self::facts($input['content']['site']) : []],
        ];
    }

    /**
     * The default Over ons page: the fixed text; only the company facts come from the settings (aboutPageModel).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function about(array $input): array
    {
        return [
            ...self::base($input, '../', 'Over ons – '.ShopLayout::SHOP_NAME, 'Aquatechshop.nl is ontstaan vanuit HVT Beregening: scherpe tarieven, een eigen technische dienst en levering op locatie.', 'over-ons/', [], 0),
            'page' => ['kind' => 'about', 'title' => 'Over ons', 'blocks' => [], 'facts' => self::facts($input['content']['site'])],
        ];
    }

    /**
     * The knowledge base overview, a rubriek page or the search in it (knowledgeIndexModel).
     *
     * @param  string  $rubriek  The chosen rubriek (empty = all).
     * @param  string  $query  The search text.
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function knowledgeIndex(string $rubriek, string $query, array $input): array
    {
        $all = ShopKnowledge::articles($input['content']['pages'], $input['today']);
        $needle = JsValue::slice(JsValue::lower(JsValue::trim($query)), ShopKnowledge::MAX_QUERY);
        $shown = array_values(array_filter($all, static fn (array $page): bool => ($rubriek === '' || ($page['rubriek'] ?? null) === $rubriek)
            && ($needle === '' || str_contains(JsValue::lower(JsValue::string($page['title'] ?? null).' '.JsValue::text($page['intro'] ?? null)), $needle))));
        $chips = [['key' => '', 'label' => 'Alles', 'path' => 'kennisbank/', 'current' => $rubriek === '']];
        foreach (ShopLayout::RUBRIEK_TITLES as $key => $label) {
            foreach ($all as $page) {
                if (($page['rubriek'] ?? null) === $key) {
                    $chips[] = ['key' => $key, 'label' => $label, 'path' => 'kennisbank/'.$key.'/', 'current' => $key === $rubriek];
                    break;
                }
            }
        }
        $title = $rubriek !== '' ? ShopLayout::RUBRIEK_TITLES[$rubriek] : 'Kennisbank';

        return [
            ...self::base($input, $rubriek !== '' ? '../../' : '../', $title.' – '.ShopLayout::SHOP_NAME, 'Advies, installatiegidsen en tips van '.ShopLayout::SHOP_NAME.'.', $needle !== '' ? null : 'kennisbank/'.($rubriek !== '' ? $rubriek.'/' : ''), [], 0),
            'page' => ['kind' => 'knowledge-index', 'title' => $title, 'rubriek' => $rubriek, 'query' => JsValue::slice($query, ShopKnowledge::MAX_QUERY), 'maxQuery' => ShopKnowledge::MAX_QUERY, 'chips' => $chips, 'cards' => array_map(static fn (array $page): array => self::knowledgeCard($page, $input['version']), $shown)],
        ];
    }

    /**
     * A knowledge base article (articleModel).
     *
     * @param  array<string, mixed>  $page  The article.
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function article(array $page, array $input): array
    {
        $products = ShopKnowledge::linkedProducts($page, $input['catalogue']);
        $rubriek = JsValue::string($page['rubriek'] ?? null);
        $rubriek = isset(ShopLayout::RUBRIEK_TITLES[$rubriek]) ? $rubriek : 'tips';
        $marked = ShopKnowledge::withHeadingIds(ShopKnowledge::listOf($page['blocks'] ?? null));
        $models = self::blockModels($marked['blocks'], $input);
        $cards = self::cards($products, $input['shop']);
        $title = JsValue::string($page['title'] ?? null);
        $intro = JsValue::text($page['intro'] ?? null);
        $description = JsValue::text($page['description'] ?? null);
        $article = ['@context' => 'https://schema.org', '@type' => 'Article', 'headline' => $page['title'] ?? null];
        if ($intro !== '' || $description !== '') {
            $article['description'] = $intro !== '' ? $intro : $description;
        }
        if (JsValue::truthy($page['publishedOn'] ?? null)) {
            $article['datePublished'] = $page['publishedOn'];
        }
        $article['publisher'] = ['@type' => 'Organization', 'name' => ShopLayout::SHOP_NAME];
        $date = ShopKnowledge::dutchDate($page['publishedOn'] ?? null);
        $fallback = $description !== '' ? $description : ($intro !== '' ? $intro : $title.' bij '.ShopLayout::SHOP_NAME.'.');

        return [
            ...self::base($input, '../../../', self::titleOf($page['seoTitle'] ?? null, $title.' – '.ShopLayout::SHOP_NAME), $fallback, ShopLayout::pagePath($page), [$article], count($cards) + self::cardCount($models)),
            'page' => [
                'kind' => 'article', 'title' => $page['title'] ?? null, 'rubriek' => $rubriek, 'rubriekTitle' => ShopLayout::RUBRIEK_TITLES[$rubriek],
                'meta' => ShopKnowledge::RUBRIEK_SINGULAR[$rubriek].($date !== '' ? ' · '.$date : '').' · '.ShopKnowledge::readingMinutes($page).' min lezen',
                'cover' => ShopImages::path($page['cover'] ?? null, $input['version']), 'intro' => $intro, 'blocks' => $models, 'headings' => $marked['headings'], 'products' => $cards,
            ],
        ];
    }

    /**
     * The advice overview /advies/ (adviceIndexModel).
     *
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function adviceIndex(array $input): array
    {
        return [
            ...self::base($input, '../', 'Advies – '.ShopLayout::SHOP_NAME, 'Advies per onderwerp van '.ShopLayout::SHOP_NAME.'.', 'advies/', [], 0),
            'page' => ['kind' => 'advice-index', 'title' => 'Advies', 'cards' => array_map(static fn (array $page): array => self::knowledgeCard($page, $input['version']), ShopKnowledge::landings($input['content']['pages'], $input['today']))],
        ];
    }

    /**
     * A landing page (landingModel).
     *
     * @param  array<string, mixed>  $page  The landing page.
     * @param  Input  $input  The page inputs.
     * @return array<string, mixed>
     */
    public static function landing(array $page, array $input): array
    {
        $products = ShopKnowledge::linkedProducts($page, $input['catalogue']);
        $mine = [];
        foreach ([...(is_array($page['codes'] ?? null) ? $page['codes'] : []), ...(is_array($page['categories'] ?? null) ? $page['categories'] : [])] as $key) {
            $mine[JsValue::string($key)] = true;
        }
        $reads = [];
        foreach (ShopKnowledge::articles($input['content']['pages'], $input['today']) as $article) {
            $keys = [...(is_array($article['codes'] ?? null) ? $article['codes'] : []), ...(is_array($article['categories'] ?? null) ? $article['categories'] : [])];
            foreach ($keys as $key) {
                if (isset($mine[JsValue::string($key)])) {
                    $reads[] = ['path' => ShopLayout::pagePath($article), 'title' => $article['title'] ?? null];
                    break;
                }
            }
            if (count($reads) === 4) {
                break;
            }
        }
        $models = self::blockModels(ShopKnowledge::listOf($page['blocks'] ?? null), $input);
        $cards = self::cards($products, $input['shop']);
        $title = JsValue::string($page['title'] ?? null);
        $intro = JsValue::text($page['intro'] ?? null);
        $description = JsValue::text($page['description'] ?? null);

        return [
            ...self::base($input, '../../', self::titleOf($page['seoTitle'] ?? null, $title.' – '.ShopLayout::SHOP_NAME), $description !== '' ? $description : ($intro !== '' ? $intro : $title.' bij '.ShopLayout::SHOP_NAME.'.'), ShopLayout::pagePath($page), [], count($cards) + self::cardCount($models)),
            'page' => ['kind' => 'landing', 'title' => $page['title'] ?? null, 'intro' => $intro, 'blocks' => $models, 'products' => $cards, 'reads' => $reads],
        ];
    }

    /**
     * The common part of every CMS model: layout, head, root and which scripts the page loads (baseOf).
     *
     * @param  Input  $input
     * @param  list<mixed>  $jsonLd
     * @return array<string, mixed>
     */
    private static function base(array $input, string $root, string $title, string $description, ?string $canonicalPath, array $jsonLd, int $cardCount): array
    {
        return [
            'layout' => ShopLayout::layout($input['content'], $input['shop'], $input['groups'], $input['plannerOn'], $input['version'], $input['today']),
            'head' => [...ShopLayout::head($input['shop'], ['title' => $title, 'description' => $description, 'canonicalPath' => $canonicalPath, 'ogImage' => '', 'ogType' => 'website', 'jsonLd' => $jsonLd], $input['version']), 'events' => ''],
            'canonical' => $canonicalPath !== null,
            'root' => $root,
            'scripts' => ['subItems' => false, 'productCards' => $cardCount > 0],
        ];
    }

    /**
     * The blocks of a page as the Vue page draws them (blockModelsOf); a products block without products is left out.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @param  Input  $input
     * @return list<array<string, mixed>>
     */
    private static function blockModels(array $blocks, array $input): array
    {
        $models = [];
        foreach ($blocks as $block) {
            $type = $block['type'] ?? null;
            if ($type === 'text') {
                $models[] = ['type' => 'text', 'html' => $block['html'] ?? null];
            } elseif ($type === 'image') {
                $models[] = ['type' => 'image', 'src' => ShopImages::path($block['image'] ?? null, $input['version']), 'alt' => $block['alt'] ?? null, 'link' => JsValue::text($block['link'] ?? null), 'caption' => JsValue::text($block['caption'] ?? null)];
            } elseif ($type === 'products') {
                $products = ShopKnowledge::productsOfBlock($block, $input['catalogue']);
                if ($products !== []) {
                    $models[] = ['type' => 'products', 'title' => JsValue::text($block['title'] ?? null), 'cards' => self::cards($products, $input['shop'])];
                }
            } elseif ($type === 'faq') {
                $models[] = ['type' => 'faq', 'title' => JsValue::text($block['title'] ?? null), 'items' => array_map(static fn (array $item): array => [
                    ...(JsValue::text($item['topic'] ?? null) !== '' ? ['topic' => JsValue::text($item['topic'])] : []),
                    'question' => $item['question'] ?? null,
                    'paragraphs' => array_map(static fn (mixed $part): array => explode("\n", (string) $part), (array) preg_split('/\n{2,}/', JsValue::string($item['answer'] ?? null))),
                ], ShopKnowledge::listOf($block['items'] ?? null))];
            } else {
                $models[] = ['type' => 'cta', 'title' => JsValue::text($block['title'] ?? null), 'text' => JsValue::text($block['text'] ?? null), 'link' => JsValue::text($block['link'] ?? null), 'button' => JsValue::text($block['button'] ?? null)];
            }
        }

        return $models;
    }

    /**
     * The cards of products (no packagings: the old page passed none either).
     *
     * @param  list<array<string, mixed>>  $products
     * @param  Flags  $shop
     * @return list<array<string, mixed>>
     */
    private static function cards(array $products, array $shop): array
    {
        return array_map(static fn (array $product): array => ShopCards::listCard($product, $shop), $products);
    }

    /**
     * How many cards the blocks hold.
     *
     * @param  list<array<string, mixed>>  $models
     */
    private static function cardCount(array $models): int
    {
        $count = 0;
        foreach ($models as $model) {
            $count += is_array($model['cards'] ?? null) ? count($model['cards']) : 0;
        }

        return $count;
    }

    /**
     * A card of the knowledge base overview (kbCardOf).
     *
     * @param  array<string, mixed>  $page
     * @return array{path: string, cover: string, meta: string, title: mixed, intro: string}
     */
    private static function knowledgeCard(array $page, string $version): array
    {
        return ['path' => ShopLayout::pagePath($page), 'cover' => ShopImages::path($page['cover'] ?? null, $version), 'meta' => ShopKnowledge::typeOf($page) === 'artikel' ? ShopKnowledge::cardMeta($page) : 'Advies', 'title' => $page['title'] ?? null, 'intro' => JsValue::text($page['intro'] ?? null)];
    }

    /**
     * The company facts of the Over ons page: only the filled-in facts (factsOf).
     *
     * @param  array<mixed>  $site
     * @return list<array{label: string, text: string, href: string}>
     */
    private static function facts(array $site): array
    {
        $contact = is_array($site['contact'] ?? null) ? $site['contact'] : [];
        $phone = JsValue::text($contact['phone'] ?? null);
        $email = JsValue::text($contact['email'] ?? null);
        $facts = [
            ['label' => 'Telefoon', 'text' => $phone, 'href' => $phone !== '' ? ContactPageModel::phoneLink($phone) : ''],
            ['label' => 'E-mail', 'text' => $email, 'href' => $email !== '' ? 'mailto:'.$email : ''],
            ['label' => 'Adres', 'text' => JsValue::text($contact['address'] ?? null), 'href' => ''],
            ['label' => 'KvK', 'text' => JsValue::text($contact['kvk'] ?? null), 'href' => ''],
        ];

        return array_values(array_filter($facts, static fn (array $fact): bool => $fact['text'] !== ''));
    }

    /** The own SEO title, or the automatic one (pageTitleOf). */
    private static function titleOf(mixed $custom, string $automatic): string
    {
        $own = JsValue::trim(JsValue::text($custom));

        return $own !== '' ? $own : $automatic;
    }
}
