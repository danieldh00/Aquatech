<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Category;
use App\Domains\Articles\PumpCurves\PumpCurve;
use App\Domains\Articles\Specifications\ArticleSpecValue;
use App\Domains\Articles\Specifications\CategorySpecAttribute;
use App\Domains\Articles\Specifications\SpecAttribute;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use App\Domains\Webshop\Storefront\Models\ShopProductFeed;
use App\Domains\Webshop\Storefront\Models\ShopSpecFilters;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Structured specifications in the shop catalogue (Melding: TAK-0160, TAK-0162): the table rows per article (group value
 * as default, kW and pk on one line, free specifications only without filled attributes, Melding: TAK-0631), the values per attribute key and the filters
 * per category.
 */
final class ShopSpecificationsTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        Cache::flush();
    }

    /**
     * @param  list<string>  $choices
     */
    private function attribute(string $name, string $type, string $unit = '', array $choices = [], bool $multiple = false): SpecAttribute
    {
        return SpecAttribute::query()->create(['name' => $name, 'type' => $type, 'unit' => $unit, 'choices' => $choices, 'multiple' => $multiple]);
    }

    /**
     * One field of an article in the catalogue answer.
     *
     * @param  array<string, array<mixed>>  $byCode
     */
    private static function field(array $byCode, string $code, string $field): mixed
    {
        return $byCode[$code][$field] ?? null;
    }

    public function test_catalogue_carries_spec_rows_values_and_filters(): void
    {
        $main = $this->category('Bronpompen');
        $motors = $this->category('Losse bronpomp motoren', $main);
        $voltage = $this->attribute('Spanning', SpecAttribute::CHOICE, '', ['230 V', '400 V']);
        $kw = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        $pk = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'pk');
        $type = $this->attribute('Pomptype', SpecAttribute::CHOICE, '', ['Beregeningspomp', 'Centrifugaalpomp'], true);
        $flow = $this->attribute('Max. pompcapaciteit', SpecAttribute::NUMBER, 'l/u');
        foreach ([[$voltage, true, 'range', null], [$kw, true, 'range', null], [$pk, false, 'range', null], [$type, false, 'range', null], [$flow, true, 'steps', 1000]] as $position => [$attribute, $filter, $mode, $step]) {
            CategorySpecAttribute::query()->create([
                'category_id' => $main->id, 'spec_attribute_id' => $attribute->id, 'position' => $position, 'filter' => $filter,
                'filter_position' => 10 - $position, 'filter_mode' => $mode, 'filter_step' => $step,
            ]);
        }

        $group = $this->shopArticle('FR', 0, ['is_group' => true, 'sale_price_cents' => null, 'category_id' => $motors->id, 'options' => [['name' => 'Variant', 'values' => ['a', 'b']]]]);
        $first = $this->shopArticle('835', 29900, ['group_id' => $group->id, 'category_id' => $motors->id, 'sub_values' => ['Variant' => 'a'], 'specifications' => [['name' => 'Kabel', 'value' => '1,5 m'], ['name' => 'Spanning', 'value' => 'oud']]]);
        $plain = $this->shopArticle('OTHER', 1000, ['specifications' => [['name' => 'Kleur', 'value' => 'rood']]]);
        $this->shopArticle('FREE', 1000, ['category_id' => $motors->id, 'specifications' => [['name' => 'Kabel', 'value' => '2 m']]]);
        foreach ([[$group, $voltage, ['230 V']], [$first, $kw, ['0.55']], [$first, $pk, ['0.75']], [$first, $type, ['Beregeningspomp', 'Centrifugaalpomp']], [$first, $flow, ['7200']]] as [$article, $attribute, $values]) {
            ArticleSpecValue::query()->create(['article_id' => $article->id, 'spec_attribute_id' => $attribute->id, 'values' => $values]);
        }

        $feed = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $byCode = [];
        foreach ((array) $feed->json('articles') as $article) {
            if (is_array($article) && is_string($article['code'] ?? null)) {
                $byCode[$article['code']] = $article;
            }
        }

        $this->assertSame([
            ['name' => 'Spanning', 'value' => '230 V'],
            ['name' => 'Vermogen', 'value' => '0,55 kW / 0,75 pk'],
            ['name' => 'Pomptype', 'value' => 'Beregeningspomp, Centrifugaalpomp'],
            ['name' => 'Max. pompcapaciteit', 'value' => '7.200 l/u'],
        ], self::field($byCode, '835', 'specifications'));
        $this->assertSame([['name' => 'Kleur', 'value' => 'rood']], self::field($byCode, 'OTHER', 'specifications'));
        // In a category with attributes, but none filled: the free specifications stay, so the table does not become empty.
        $this->assertSame([['name' => 'Kabel', 'value' => '2 m']], self::field($byCode, 'FREE', 'specifications'));
        $this->assertSame(['spanning' => ['230 V'], 'vermogen-kw' => ['0.55'], 'vermogen-pk' => ['0.75'], 'pomptype' => ['Beregeningspomp', 'Centrifugaalpomp'], 'max-pompcapaciteit' => ['7200']], self::field($byCode, '835', 'spec_values'));
        $this->assertSame([], self::field($byCode, 'OTHER', 'spec_values'));
        // The filter settings of a sub-article come from its artikelgroep's category.
        $this->assertSame($motors->id, self::field($byCode, '835', 'spec_category_id'));

        /** @var list<array{key: string, mode: string, step: float|null}> $filters */
        $filters = (array) $feed->json('specs.filters.'.$motors->id);
        $this->assertSame(['max-pompcapaciteit', 'vermogen-kw', 'spanning'], array_column($filters, 'key'));
        $this->assertSame(['steps', 'range', 'list'], array_column($filters, 'mode'));
        $this->assertEquals(1000, $filters[0]['step']);
        $this->assertContains(['key' => 'spanning', 'name' => 'Spanning', 'type' => 'keuzelijst', 'unit' => '', 'choices' => ['230 V', '400 V']], (array) $feed->json('specs.attributes'));
        $this->assertSame('OTHER', $plain->code);
    }

    public function test_a_range_is_one_row_and_a_filter_on_what_the_customer_needs(): void
    {
        $main = $this->category('Bronpompen');
        $flow = $this->attribute('Min - max debiet', SpecAttribute::RANGE, 'liter per uur');
        $kw = $this->attribute('Vermogen', SpecAttribute::RANGE, 'kW');
        foreach ([$flow, $kw] as $position => $attribute) {
            CategorySpecAttribute::query()->create(['category_id' => $main->id, 'spec_attribute_id' => $attribute->id, 'position' => $position, 'filter' => $position === 0, 'filter_position' => 0, 'filter_mode' => 'range']);
        }
        $pump = $this->shopArticle('POMP', 1000, ['category_id' => $main->id]);
        foreach ([[$flow, ['1800', '5400']], [$kw, ['0.37']]] as [$attribute, $values]) {
            ArticleSpecValue::query()->create(['article_id' => $pump->id, 'spec_attribute_id' => $attribute->id, 'values' => $values]);
        }

        $feed = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $this->assertSame([['name' => 'Min - max debiet', 'value' => '1.800 - 5.400 liter per uur'], ['name' => 'Vermogen', 'value' => '0,37 kW']], $feed->json('articles.0.specifications'));
        $this->assertSame(['contains'], array_column((array) $feed->json('specs.filters.'.$main->id), 'mode'));
    }

    public function test_a_pump_curve_reaches_the_product_page_only_with_the_switch_and_points(): void
    {
        $main = $this->category('Bronpompen');
        $pumps = $this->category('Complete bronpompen', $main);
        $group = $this->shopArticle('S4', 0, ['is_group' => true, 'sale_price_cents' => null, 'category_id' => $pumps->id, 'options' => [['name' => 'Variant', 'values' => ['4/9', '4/14', '8/7']]]]);
        $ids = [];
        foreach (['4/9', '4/14', '8/7'] as $sort => $variant) {
            $ids[$variant] = $this->shopArticle('S4-'.$sort, 1000, ['group_id' => $group->id, 'category_id' => $pumps->id, 'sub_values' => ['Variant' => $variant], 'sub_sort' => $sort + 1])->id;
        }
        PumpCurve::query()->create(['article_id' => $ids['4/9'], 'points' => [['flow' => 0, 'head' => 62], ['flow' => 1.8, 'head' => 56]]]);
        PumpCurve::query()->create(['article_id' => $ids['4/14'], 'points' => [['flow' => 0, 'head' => 96], ['flow' => 5.4, 'head' => 39]]]);

        config(['inertia.ssr.url' => 'http://ssr.test:13714', 'inertia.ssr.ensure_bundle_exists' => false, 'inertia.ssr.enabled' => true]);
        Http::fake(['ssr.test:13714/*' => Http::response(['head' => [], 'body' => '<div id="app"></div>'])]);
        $curves = function (string $code): mixed {
            Cache::store('file')->flush();
            $slug = data_get((new ShopModelSource)->catalogue(), 'products.0.slug');
            $this->assertIsString($slug);
            $response = $this->app->handle(Request::create("/product/{$slug}/?v={$code}"));
            TestResponse::fromBaseResponse($response)->assertOk();

            return data_get(Http::recorded()->map(static fn (array $pair): array => $pair[0]->data())->last(), 'props.model.details.pumpCurves');
        };
        $this->assertNull($curves('S4-0'));

        $main->forceFill(['pump_curve' => true])->save();
        $first = ['label' => '4/9', 'current' => true, 'points' => [[0, 62], [1.8, 56]]];
        $second = ['label' => '4/14', 'current' => false, 'points' => [[0, 96], [5.4, 39]]];
        $this->assertEquals([$first, $second], $curves('S4-0'));
        $this->assertEquals([[...$first, 'current' => false], [...$second, 'current' => true]], $curves('S4-1'));
        // The chosen variant has no points: no section, also when the others have them.
        $this->assertNull($curves('S4-2'));
    }

    public function test_an_explanation_for_customers_goes_along_once_and_reaches_rows_and_filter(): void
    {
        $category = $this->category('Bronpompen');
        $kw = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        $pk = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'pk');
        $head = $this->attribute('Opvoerhoogte', SpecAttribute::NUMBER, 'm');
        $flow = $this->attribute('Capaciteit', SpecAttribute::NUMBER, 'l/u');
        $pk->update(['customer_help' => 'Hoe sterk de motor is.', 'search_hints' => 'P2, rated power']);
        $head->update(['customer_help' => "Hoe hoog de pomp perst.\n10 meter is <1 bar>."]);
        foreach ([$kw, $pk, $head, $flow] as $position => $attribute) {
            CategorySpecAttribute::query()->create(['category_id' => $category->id, 'spec_attribute_id' => $attribute->id, 'position' => $position, 'filter' => true, 'filter_position' => $position, 'filter_mode' => 'range']);
        }
        $filled = $this->shopArticle('PUMP', 1000, ['category_id' => $category->id]);
        // Without filled attributes the free specifications show; the same name gets the same explanation.
        $this->shopArticle('FREE', 1000, ['category_id' => $category->id, 'specifications' => [['name' => 'opvoerhoogte', 'value' => '40 m'], ['name' => 'Vermogen', 'value' => '1 kW']]]);
        foreach ([[$kw, '0.75'], [$pk, '1'], [$head, '57'], [$flow, '4000']] as [$attribute, $value]) {
            ArticleSpecValue::query()->create(['article_id' => $filled->id, 'spec_attribute_id' => $attribute->id, 'values' => [$value]]);
        }

        /** @var array<string, mixed> $feed */
        $feed = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->json();
        $specs = is_array($feed['specs'] ?? null) ? $feed['specs'] : [];
        $details = ShopProductFeed::of($feed)['details'];
        $help = ShopProductFeed::specHelp($specs);
        $text = "Hoe hoog de pomp perst.\n10 meter is <1 bar>.";

        $this->assertSame([
            ['name' => 'Vermogen', 'value' => '0,75 kW / 1 pk', 'help' => 'Hoe sterk de motor is.'],
            ['name' => 'Opvoerhoogte', 'value' => '57 m', 'help' => $text],
            ['name' => 'Capaciteit', 'value' => '4.000 l/u'],
        ], ShopProductFeed::explained($details['PUMP']['specifications'], $help));
        // Two attributes are called Vermogen: a free row with that name gets no explanation, it could be the wrong one.
        $this->assertSame([['name' => 'opvoerhoogte', 'value' => '40 m', 'help' => $text], ['name' => 'Vermogen', 'value' => '1 kW']], ShopProductFeed::explained($details['FREE']['specifications'], $help));
        $this->assertSame(1, substr_count((string) json_encode($feed), 'Hoe hoog de pomp perst.'));
        // The search terms of the admin never reach the shop (Melding: TAK-0642).
        $this->assertStringNotContainsString('rated power', (string) json_encode($feed));
    }

    public function test_a_filter_gets_the_explanation_of_its_attribute_only_when_there_is_one(): void
    {
        $specs = [
            'attributes' => [['key' => 'hoogte', 'name' => 'Hoogte', 'type' => 'getal', 'unit' => 'm', 'choices' => [], 'help' => 'Hoe hoog.'], ['key' => 'kleur', 'name' => 'Kleur', 'type' => 'keuzelijst', 'unit' => '', 'choices' => ['rood'], 'help' => 'Welke kleur.'], ['key' => 'druk', 'name' => 'Druk', 'type' => 'getal', 'unit' => 'bar', 'choices' => []]],
            'filters' => ['cat' => [['key' => 'hoogte', 'position' => 0, 'mode' => 'range', 'step' => null], ['key' => 'kleur', 'position' => 1, 'mode' => 'list', 'step' => null], ['key' => 'druk', 'position' => 2, 'mode' => 'range', 'step' => null]]],
        ];
        $articleOf = static fn (string $code): array => ['code' => $code, 'spec_category_id' => 'cat', 'spec_values' => ['hoogte' => ['57'], 'kleur' => ['rood'], 'druk' => ['5']]];
        $groups = ShopSpecFilters::apply([['code' => 'PUMP']], $specs, $articleOf, [])['model']['groups'] ?? [];
        $this->assertSame(['Hoe hoog.', 'Welke kleur.', null], array_map(static fn (array $group): mixed => $group['help'] ?? null, $groups));
    }

    /** Melding: TAK-0629: variant > main product > subcategory > parent category, and never a filter by itself. */
    public function test_a_category_default_fills_the_table_where_nothing_was_filled_in(): void
    {
        $main = $this->category('Bronpompen');
        $complete = $this->category('Complete bronpompen', $main);
        $voltage = $this->attribute('Spanning', SpecAttribute::CHOICE, '', ['230 V', '400 V']);
        $material = $this->attribute('Materiaal', SpecAttribute::TEXT);
        $dryRun = $this->attribute('Droogloopbeveiliging', SpecAttribute::YES_NO);
        foreach ([[$main, $voltage, ['230 V']], [$main, $material, ['RVS']], [$main, $dryRun, ['nee']], [$complete, $dryRun, ['ja']]] as $position => [$category, $attribute, $default]) {
            CategorySpecAttribute::query()->create(['category_id' => $category->id, 'spec_attribute_id' => $attribute->id, 'position' => $position, 'default_values' => $default]);
        }
        $group = $this->shopArticle('GRP', 0, ['is_group' => true, 'sale_price_cents' => null, 'category_id' => $complete->id, 'options' => [['name' => 'Variant', 'values' => ['a', 'b']]]]);
        $own = $this->shopArticle('GRP-A', 1000, ['group_id' => $group->id, 'category_id' => $complete->id, 'sub_values' => ['Variant' => 'a']]);
        $this->shopArticle('GRP-B', 1000, ['group_id' => $group->id, 'category_id' => $complete->id, 'sub_values' => ['Variant' => 'b']]);
        // A free specification that was typed on the article is a filled-in value too.
        $this->shopArticle('LOS', 1000, ['category_id' => $complete->id, 'specifications' => [['name' => 'Materiaal', 'value' => 'Messing']]]);
        $this->shopArticle('PARENT', 1000, ['category_id' => $main->id]);
        ArticleSpecValue::query()->create(['article_id' => $group->id, 'spec_attribute_id' => $voltage->id, 'values' => ['400 V']]);
        ArticleSpecValue::query()->create(['article_id' => $own->id, 'spec_attribute_id' => $material->id, 'values' => ['Brons']]);

        $feed = $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk();
        $tables = [];
        $values = [];
        /** @var list<array{code: string, specifications: list<array{name: string, value: string}>, spec_values: array<string, list<string>>}> $articles */
        $articles = (array) $feed->json('articles');
        foreach ($articles as $article) {
            $table = array_column($article['specifications'], 'value', 'name');
            ksort($table);
            $tables[$article['code']] = $table;
            $values[$article['code']] = $article['spec_values'];
        }

        $this->assertSame(['Droogloopbeveiliging' => 'Ja', 'Materiaal' => 'Brons', 'Spanning' => '400 V'], $tables['GRP-A']);
        $this->assertSame(['Droogloopbeveiliging' => 'Ja', 'Materiaal' => 'RVS', 'Spanning' => '400 V'], $tables['GRP-B']);
        $this->assertSame(['Droogloopbeveiliging' => 'Ja', 'Materiaal' => 'Messing', 'Spanning' => '230 V'], $tables['LOS']);
        $this->assertSame(['Droogloopbeveiliging' => 'Nee', 'Materiaal' => 'RVS', 'Spanning' => '230 V'], $tables['PARENT']);
        $this->assertSame(['230 V'], $values['PARENT']['spanning'] ?? null);
        $this->assertSame([], (array) $feed->json('specs.filters'));
    }

    /** Melding: TAK-0629: a default never stands next to other information of the article itself. */
    public function test_a_category_default_never_contradicts_what_the_article_says(): void
    {
        $category = $this->category('Bronpompen');
        $kw = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'kW');
        $pk = $this->attribute('Vermogen', SpecAttribute::NUMBER, 'pk');
        $material = $this->attribute('Materiaal', SpecAttribute::TEXT);
        foreach ([[$kw, ['0.75']], [$pk, ['1']], [$material, ['RVS']]] as $position => [$attribute, $default]) {
            CategorySpecAttribute::query()->create(['category_id' => $category->id, 'spec_attribute_id' => $attribute->id, 'position' => $position, 'default_values' => $default]);
        }
        $free = [['name' => 'Materiaal', 'value' => 'Messing'], ['name' => 'Kleur', 'value' => 'rood']];
        $pump = $this->shopArticle('PUMP', 1000, ['category_id' => $category->id, 'specifications' => $free]);
        $this->shopArticle('FREE', 1000, ['category_id' => $category->id, 'specifications' => $free]);
        ArticleSpecValue::query()->create(['article_id' => $pump->id, 'spec_attribute_id' => $kw->id, 'values' => ['2']]);

        /** @var list<array{code: string, specifications: list<array{name: string, value: string}>}> $articles */
        $articles = (array) $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->json('articles');
        $tables = array_column($articles, 'specifications', 'code');

        $this->assertSame([['name' => 'Vermogen', 'value' => '2 kW']], $tables['PUMP']);
        $this->assertSame([['name' => 'Vermogen', 'value' => '0,75 kW / 1 pk'], ...$free], $tables['FREE']);
    }

    /** Melding: TAK-0629: kW and pk of one line come from one level; a second kW attribute keeps its own default. */
    public function test_defaults_for_kw_and_pk_always_match(): void
    {
        $main = $this->category('Bronpompen');
        $heavy = $this->category('Zware bronpompen', $main);
        $input = $this->attribute('Opgenomen vermogen', SpecAttribute::NUMBER, 'kW');
        $kw = $this->attribute('Motorvermogen', SpecAttribute::NUMBER, 'kW');
        $pk = $this->attribute('Motorvermogen', SpecAttribute::NUMBER, 'pk');
        foreach ([[$main, $kw, 0, ['0.75']], [$main, $pk, 1, ['1']], [$main, $input, 2, null], [$heavy, $kw, 0, ['2.2']]] as [$category, $attribute, $position, $default]) {
            CategorySpecAttribute::query()->create(['category_id' => $category->id, 'spec_attribute_id' => $attribute->id, 'position' => $position, 'default_values' => $default]);
        }
        $this->shopArticle('MAIN', 1000, ['category_id' => $main->id]);
        $this->shopArticle('HEAVY', 1000, ['category_id' => $heavy->id]);
        $own = $this->shopArticle('OWN', 1000, ['category_id' => $main->id]);
        ArticleSpecValue::query()->create(['article_id' => $own->id, 'spec_attribute_id' => $input->id, 'values' => ['1.1']]);

        /** @var list<array{code: string, specifications: list<array{name: string, value: string}>}> $articles */
        $articles = (array) $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->json('articles');
        $tables = array_column($articles, 'specifications', 'code');

        $this->assertSame([['name' => 'Motorvermogen', 'value' => '0,75 kW / 1 pk']], $tables['MAIN']);
        $this->assertSame([['name' => 'Motorvermogen', 'value' => '2,2 kW']], $tables['HEAVY']);
        $this->assertSame([['name' => 'Motorvermogen', 'value' => '0,75 kW'], ['name' => 'Opgenomen vermogen', 'value' => '1,1 kW']], $tables['OWN']);
    }

    /** Melding: TAK-0638: the order dragged in Beheer, also for an article in a subcategory that changed it. */
    public function test_the_table_follows_the_order_that_was_dragged_per_category(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $main = $this->category('Bronpompen');
        $complete = $this->category('Complete bronpompen', $main);
        $ids = [];
        foreach (['Alfa', 'Bravo', 'Charlie', 'Delta'] as $name) {
            $ids[$name] = $this->attribute($name, SpecAttribute::TEXT)->id;
        }
        $drag = fn (Category $category, string ...$names): TestResponse => $this->putJson("/api/articles/categories/{$category->id}/specs", ['rows' => array_map(static fn (string $name, int|string $position): array => ['spec_attribute_id' => $ids[$name], 'position' => $position, 'required' => false, 'filter' => false, 'filter_position' => 0, 'filter_mode' => 'range', 'filter_step' => null, 'default' => ''], $names, array_keys($names))])->assertOk();
        foreach ([['MAIN', $main], ['SUB', $complete]] as [$code, $category]) {
            $article = $this->shopArticle($code, 1000, ['category_id' => $category->id]);
            foreach ($ids as $name => $id) {
                ArticleSpecValue::query()->create(['article_id' => $article->id, 'spec_attribute_id' => $id, 'values' => [$name]]);
            }
        }
        $order = function (string $code): array {
            Cache::flush();
            /** @var list<array{code: string, specifications: list<array{name: string, value: string}>}> $articles */
            $articles = (array) $this->getJson('/api/shop/catalogue', $this->shopHeaders())->assertOk()->json('articles');

            return array_column(array_column($articles, 'specifications', 'code')[$code], 'name');
        };

        $drag($main, 'Delta', 'Bravo', 'Alfa', 'Charlie');
        $this->assertSame(['Delta', 'Bravo', 'Alfa', 'Charlie'], $order('MAIN'));
        $this->assertSame(['Delta', 'Bravo', 'Alfa', 'Charlie'], $order('SUB'));
        $drag($complete, 'Charlie', 'Delta', 'Alfa', 'Bravo');
        $this->assertSame(['Delta', 'Bravo', 'Alfa', 'Charlie'], $order('MAIN'));
        $this->assertSame(['Charlie', 'Delta', 'Alfa', 'Bravo'], $order('SUB'));
    }
}
