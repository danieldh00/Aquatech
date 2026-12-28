<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditEntry;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

final class ArticlesTest extends TestCase
{
    use ArticleTestHelpers, RecordsApiContract, RefreshDatabase;

    public function test_guest_gets_401(): void
    {
        $id = (string) Str::uuid7();

        $this->getJson('/api/articles')->assertUnauthorized();
        $this->getJson('/api/articles/catalogue')->assertUnauthorized();
        $this->postJson('/api/articles', $this->articleInput())->assertUnauthorized();
        $this->getJson("/api/articles/{$id}")->assertUnauthorized();
        $this->putJson("/api/articles/{$id}", $this->articleInput())->assertUnauthorized();
        $this->deleteJson("/api/articles/{$id}")->assertUnauthorized();
    }

    public function test_user_without_voorraad_gets_403_also_for_an_unknown_id(): void
    {
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $id = (string) Str::uuid7();

        $this->getJson('/api/articles')->assertForbidden();
        $this->getJson('/api/articles/catalogue')->assertForbidden();
        $this->postJson('/api/articles', $this->articleInput())->assertForbidden();
        $this->getJson("/api/articles/{$id}")->assertForbidden();
        $this->putJson("/api/articles/{$id}/aliases", ['aliases' => []])->assertForbidden();
        $this->deleteJson("/api/articles/{$id}")->assertForbidden();
    }

    public function test_unknown_article_is_404(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = (string) Str::uuid7();

        $this->getJson("/api/articles/{$id}")->assertNotFound();
        $this->putJson("/api/articles/{$id}", $this->articleInput())->assertNotFound();
        $this->postJson("/api/articles/{$id}/archive")->assertNotFound();
        $this->putJson("/api/articles/{$id}/packagings", ['packagings' => []])->assertNotFound();
        $this->deleteJson("/api/articles/{$id}")->assertNotFound();
    }

    public function test_store_with_a_free_code_and_show(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $category = $this->category();

        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['category_id' => $category->id, 'ean' => '8712345678906']))
            ->assertCreated()
            ->assertJsonPath('code', 'SPR-100')
            ->assertJsonPath('ean', '8712345678906')
            ->assertJsonPath('sale_price_cents', 1995)
            ->assertJsonPath('price.margin_pct', 49.9));

        $this->getJson("/api/articles/{$id}")->assertOk()->assertJsonPath('category_id', $category->id)->assertJsonPath('is_group', false);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.created')->where('user_id', $user->id)->exists());
    }

    public function test_store_builds_the_speaking_code_from_the_kind(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $input = $this->articleInput(['code' => null, 'sub_group_id' => $kind->id, 'diameter' => '20', 'thread' => '1/2"']);

        $this->getJson("/api/articles/code-proposal?sub_group_id={$kind->id}&diameter=20&thread=3/4")
            ->assertOk()->assertJsonPath('code', 'UD.KBI.20.34')->assertJsonPath('taken', false);
        $this->postJson('/api/articles', [...$input, 'code' => 'ANDERS'])->assertCreated()->assertJsonPath('code', 'UD.KBI.20.12')
            ->assertJsonPath('sub_group_id', $kind->id);
        $this->postJson('/api/articles', $input)->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/articles', [...$input, 'thread' => '7/9"'])->assertUnprocessable()->assertJsonValidationErrors('thread');
        $this->postJson('/api/articles', [...$input, 'diameter' => ''])->assertUnprocessable()->assertJsonValidationErrors('diameter');
    }

    public function test_an_article_group_with_kind_gets_a_suffix_and_sub_items_sort_small_to_large(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $group = [
            ...$this->articleInput(['code' => null, 'sub_group_id' => $kind->id]),
            'is_group' => true,
            'options' => [['name' => 'Maat', 'values' => ['20 x 1/2"', '25 x 3/4"']]],
        ];

        $id = $this->idOf($this->postJson('/api/articles', $group)->assertCreated()->assertJsonPath('code', 'UD.KBI'));
        $this->postJson('/api/articles', $group)->assertCreated()->assertJsonPath('code', 'UD.KBI-2');

        $this->postJson("/api/articles/{$id}/sub-items", ['values' => ['Maat' => '25 x 3/4"'], 'diameter' => '25', 'thread' => '34'])
            ->assertCreated();
        $this->postJson("/api/articles/{$id}/sub-items", ['values' => ['maat' => '20 x 1/2"'], 'diameter' => '20', 'thread' => '12'])
            ->assertCreated()
            ->assertJsonPath('sub_items.0.code', 'UD.KBI.20.12')
            ->assertJsonPath('sub_items.1.code', 'UD.KBI.25.34');
        $this->postJson("/api/articles/{$id}/sub-items", ['values' => ['Maat' => '20 x 1/2"'], 'diameter' => '20', 'thread' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('values.Maat');
        $this->postJson("/api/articles/{$id}/sub-items", ['values' => ['Maat' => '32 x 1"'], 'diameter' => '32'])
            ->assertCreated();

        $sub = Article::query()->where('code', 'UD.KBI.20.12')->firstOrFail();
        $this->assertSame($id, $sub->group_id);
        $this->assertSame(['Maat' => '20 x 1/2"'], $sub->sub_values);
        $this->deleteJson("/api/articles/{$id}")->assertUnprocessable()->assertJsonValidationErrors('article');
    }

    public function test_a_category_is_required_for_a_new_article_and_for_changing_one(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->postJson('/api/articles', $this->articleInput(['category_id' => null]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput())->assertCreated());

        $this->putJson("/api/articles/{$id}", $this->articleInput(['category_id' => null]))->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->putJson("/api/articles/{$id}", $this->articleInput(['name' => 'Nieuwe naam']))->assertOk();
        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$id], 'category_id' => null])->assertUnprocessable()->assertJsonValidationErrors('category_id');
    }

    public function test_an_older_article_without_category_can_still_be_saved(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput())->assertCreated());
        Article::query()->whereKey($id)->update(['category_id' => null]);

        $this->putJson("/api/articles/{$id}", $this->articleInput(['category_id' => null, 'name' => 'Nog zonder categorie']))->assertOk();
    }

    public function test_a_sub_article_inherits_its_category_and_is_saved_without_one(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $kind = $this->kind();
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => null, 'sub_group_id' => $kind->id]), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['20 x 1/2"']]]])->assertCreated());
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '20 x 1/2"'], 'diameter' => '20', 'thread' => '12'])->assertCreated();
        $sub = Article::query()->where('code', 'UD.KBI.20.12')->firstOrFail();
        $sub->forceFill(['category_id' => null])->save();

        $this->putJson("/api/articles/{$sub->id}", $this->articleInput(['code' => 'UD.KBI.20.12', 'category_id' => null, 'name' => 'Aangepast']))->assertOk();
    }

    public function test_store_rejects_wrong_input_with_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/articles', $this->articleInput())->assertCreated();

        $this->postJson('/api/articles', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'unit', 'vat_rate', 'price_mode']);
        $this->postJson('/api/articles', $this->articleInput(['code' => 'spr-100']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'met spatie']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X1', 'unit' => 'emmer']))->assertUnprocessable()->assertJsonValidationErrors('unit');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X1', 'ean' => '8712345678900']))->assertUnprocessable()->assertJsonValidationErrors('ean');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X1', 'vat_rate' => 6]))->assertUnprocessable()->assertJsonValidationErrors('vat_rate');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X1', 'price_mode' => 'factor', 'cost_price_cents' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('cost_price_cents');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X1', 'category_id' => $this->category()->parent_id]))
            ->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/api/articles', $this->articleInput(['code' => 'X1', 'options' => [['name' => 'Maat', 'values' => ['A']]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('options');
    }

    public function test_a_group_without_kind_proposes_the_code_from_group_code_and_value(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Diameter', 'values' => ['16', '20 mm']]]]));

        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Diameter' => '16']])->assertCreated();
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Diameter' => '20 mm']])->assertCreated();
        $this->assertSame(['GRP-16', 'GRP-20-mm'], Article::query()->where('group_id', $group)->orderBy('code')->pluck('code')->all());
    }

    public function test_a_sub_article_may_have_a_new_value_and_a_missing_value_names_its_option(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['63 x 32 x 63 mm']]]]));

        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => ''], 'code' => 'XW-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('values.Maat');
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '60 x 32 x 60 mm'], 'code' => 'XW-1', 'diameter' => null, 'thread' => null, 'cost_price_cents' => 100, 'sale_price_cents' => 300])
            ->assertCreated()->assertJsonPath('options.0.values.1', '60 x 32 x 60 mm');
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '60 X 32 X 60 MM'], 'code' => 'XW-2'])
            ->assertUnprocessable()->assertJsonValidationErrors('values.Maat');
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '75 x 50 x 75 mm'], 'code' => 'XW-1'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_update_keeps_the_code_and_group_fields_flow_to_sub_items(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'rood'], 'code' => 'GRP-R'])->assertCreated();

        $this->putJson("/api/articles/{$group}", [...$this->articleInput(['code' => 'NIEUW', 'unit' => 'm', 'vat_rate' => 9]), 'options' => [['name' => 'Kleur', 'values' => ['rood', 'blauw']]]])
            ->assertOk()->assertJsonPath('code', 'GRP')->assertJsonPath('unit', 'm');
        $sub = Article::query()->where('code', 'GRP-R')->firstOrFail();
        $this->assertSame('m', $sub->unit);
        $this->assertSame(9, $sub->vat_rate);
    }

    public function test_list_searches_code_name_ean_and_old_numbers_and_hides_sub_items_without_search(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'name' => 'Druppelslang'])));
        $this->postJson('/api/articles', $this->articleInput(['code' => 'B-2', 'name' => 'Sproeier', 'ean' => '4006381333931']))->assertCreated();
        $this->putJson("/api/articles/{$first}/aliases", ['aliases' => ['OUD-777']])->assertOk()->assertJsonPath('aliases.0.alias', 'OUD-777');

        $this->getJson('/api/articles')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/articles?q=oud-777')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', 'A-1');
        $this->getJson('/api/articles?q=4006381333931')->assertOk()->assertJsonPath('data.0.code', 'B-2');
        $this->getJson('/api/articles?q=sproei')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/articles?status=fout')->assertUnprocessable();

        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        $this->getJson('/api/articles?per_page=1')->assertOk();
        // Role of the user, count and page (with the sub-item counts), group members, stock levels, reservations, stock
        // value, work order counts, promos and webshop link: a fixed number per page.
        $this->assertLessThanOrEqual(10, $queries);
    }

    public function test_the_concept_filter_shows_articles_that_are_not_published_in_the_webshop(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $live = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'LIVE-1'])));
        $this->postJson('/api/articles', $this->articleInput(['code' => 'NOTERMS-1']))->assertCreated();
        $draft = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'DRAFT-1'])));
        $terms = new ShopArticleTerms;
        $terms->forceFill(['article_id' => $live, 'published' => true])->save();
        $terms = new ShopArticleTerms;
        $terms->forceFill(['article_id' => $draft, 'published' => false])->save();

        $this->getJson('/api/articles')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/articles?concept=1')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/articles?concept=0')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/articles?concept=ja')->assertUnprocessable();
    }

    public function test_a_picker_finds_a_group_behind_a_page_full_of_sub_articles(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'Z-1', 'name' => 'Koppeling']), 'is_group' => true]));
        foreach (['A-1', 'A-2'] as $code) {
            $this->postJson('/api/articles', $this->articleInput(['code' => $code, 'name' => "Koppeling {$code}"]))->assertCreated();
        }

        $this->getJson('/api/articles?q=koppeling&pick=groep&per_page=1')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $group);
        $this->getJson('/api/articles?q=koppeling&pick=los')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/articles?q=koppeling&pick=artikel')->assertOk()->assertJsonPath('total', 2);
        $this->getJson('/api/articles?pick=iets')->assertUnprocessable();
    }

    public function test_a_grouped_search_shows_the_group_of_a_found_sub_article_and_pickers_still_get_the_sub_article(): void
    {
        // Melding: TAK-0143 (point 4a of TAK-0081): the article list never shows a sub-article as a loose row.
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'GRP-2', 'name' => 'Koppeling'])));
        $sub = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'GRP-2.32', 'name' => 'Koppeling 32 mm'])));
        $this->postJson('/api/articles', $this->articleInput(['code' => 'LOS-32', 'name' => 'Los 32 mm']))->assertCreated();
        DB::table('articles')->where('id', $group)->update(['is_group' => true]);
        DB::table('articles')->where('id', $sub)->update(['group_id' => $group]);

        $grouped = $this->getJson('/api/articles?q=32&grouped=1')->assertOk()->assertJsonPath('total', 2)->json('data');
        $this->assertIsArray($grouped);
        $this->assertEqualsCanonicalizing(['GRP-2', 'LOS-32'], array_column($grouped, 'code'));
        $picker = $this->getJson('/api/articles?q=32')->assertOk()->json('data');
        $this->assertIsArray($picker);
        $this->assertEqualsCanonicalizing(['GRP-2.32', 'LOS-32'], array_column($picker, 'code'));
        $this->getJson('/api/articles?q=32&grouped=iets')->assertUnprocessable();
    }

    public function test_the_supplier_delivers_filter_lists_exactly_the_articles_with_the_option_on_also_sub_articles(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $loose = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'DROP-1'])));
        $this->postJson('/api/articles', $this->articleInput(['code' => 'OWN-1']))->assertCreated();
        $group = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'GRP-1'])));
        $sub = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'GRP-1.20'])));
        DB::table('articles')->where('id', $group)->update(['is_group' => true]);
        DB::table('articles')->where('id', $sub)->update(['group_id' => $group]);
        DB::table('articles')->whereIn('id', [$loose, $sub])->update(['supplier_delivers' => true]);

        // The sub-article is listed itself (the group never carries the option), so bulk edit can switch it off.
        $on = $this->getJson('/api/articles?supplier_delivers=aan')->assertOk()->assertJsonPath('total', 2)->json('data');
        $this->assertIsArray($on);
        $this->assertEqualsCanonicalizing(['DROP-1', 'GRP-1.20'], array_column($on, 'code'));
        $ids = $this->getJson('/api/articles/ids?supplier_delivers=aan')->assertOk()->assertJsonPath('total', 2)->json('data');
        $this->assertIsArray($ids);
        $this->assertEqualsCanonicalizing([$loose, $sub], array_column($ids, 'id'));
        $off = $this->getJson('/api/articles?supplier_delivers=uit')->assertOk()->json('data');
        $this->assertIsArray($off);
        $this->assertEqualsCanonicalizing(['GRP-1', 'OWN-1'], array_column($off, 'code'));
        $this->getJson('/api/articles')->assertOk()->assertJsonPath('total', 3);
        $this->getJson('/api/articles?supplier_delivers=ja')->assertUnprocessable();

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$loose, $sub], 'supplier_delivers' => false])->assertOk();
        $this->getJson('/api/articles?supplier_delivers=aan')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_catalogue_gives_the_lists_and_kpis(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $category = $this->category();
        $this->postJson('/api/articles', $this->articleInput(['category_id' => $category->id]))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'ZONDER']))->assertCreated();
        // An older article without category (they exist from before the rule): made by hand.
        Article::query()->where('code', 'ZONDER')->update(['category_id' => null]);

        $response = $this->getJson('/api/articles/catalogue')->assertOk()
            ->assertJsonPath('kpis.articles', 2)
            ->assertJsonPath('kpis.without_category', 1)
            ->assertJsonPath('price_settings.rounding_mode', 'cent');
        /** @var list<array<string, mixed>> $units */
        $units = $response->json('units');
        /** @var list<array<string, mixed>> $categories */
        $categories = $response->json('categories');
        $this->assertContains('st', array_column($units, 'name'));
        $counts = array_column($categories, 'article_count', 'name');
        $this->assertSame(1, $counts['Beregening']);
        $this->assertSame(1, $counts['Sproeiers']);
    }

    public function test_archive_restore_and_delete(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput()));

        $this->postJson("/api/articles/{$id}/archive")->assertOk()->assertJsonPath('archived', true);
        $this->getJson('/api/articles?status=archief')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/articles')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/articles?status=alle')->assertOk()->assertJsonPath('total', 1);
        $this->postJson("/api/articles/{$id}/restore")->assertOk()->assertJsonPath('archived', false);
        $this->deleteJson("/api/articles/{$id}")->assertNoContent();
        $this->assertSame(0, Article::query()->count());
    }

    public function test_cost_price_changes_on_the_article_form_keep_a_history_row_also_without_supplier(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['cost_price_cents' => 410]))->assertCreated());

        $this->putJson("/api/articles/{$id}", $this->articleInput(['cost_price_cents' => 650]))->assertOk()->assertJsonPath('cost_price_cents', 650);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['cost_price_cents' => 650]))->assertOk();

        $rows = ArticleCostHistory::query()->where('article_id', $id)->orderBy('created_at')->get();
        $this->assertCount(2, $rows);
        $this->assertNull($rows[0]->old_cost_price_cents);
        $this->assertSame(410, $rows[0]->cost_price_cents);
        $this->assertSame(410, $rows[1]->old_cost_price_cents);
        $this->assertSame(650, $rows[1]->cost_price_cents);
        $this->assertSame('artikel', $rows[1]->source);

        $history = $this->getJson("/api/purchasing/articles/{$id}/price-history")->assertOk()->assertJsonCount(2, 'history');
        $rowsJson = $history->json('history');
        $this->assertIsArray($rowsJson);
        $this->assertContains(650, array_column($rowsJson, 'cost_price_cents'));
    }

    public function test_contract_of_an_article_with_and_without_purchase_prices(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->assertContract('article-admin', $this->postJson('/api/articles', $this->articleInput(['code' => 'SPR-100']))->assertCreated());

        $this->actingAs(User::factory()->withRights('artikelen.volledig')->create());
        $created = $this->postJson('/api/articles', $this->articleInput(['code' => 'SPR-200']))->assertCreated();
        $this->assertContract('article-created-no-prices', $created);
        $this->assertContract('article-no-prices', $this->getJson('/api/articles/'.$this->idOf($created))->assertJsonMissingPath('price.factor'));
    }

    public function test_a_page_that_was_left_open_does_not_put_old_prices_or_weight_back(): void
    {
        // Melding: TAK-0525 (D-030, D-008).
        $this->actingAs(User::factory()->admin()->create());
        $input = $this->articleInput(['price_mode' => 'factor', 'price_factor' => 1.5]);
        $created = $this->postJson('/api/articles', $input)->assertCreated();
        $id = $this->idOf($created);
        $loaded = $created->json();
        $this->assertIsArray($loaded);
        $loaded = array_intersect_key($loaded, array_flip(['cost_price_cents', 'transport_cost_cents', 'sale_price_cents', 'business_price_cents', 'price_mode', 'price_factor', 'weight_grams']));
        $this->assertCount(7, $loaded);
        // Another way to write the same factor is no change.
        $this->putJson("/api/articles/{$id}", [...$input, 'loaded' => [...$loaded, 'price_factor' => '1.5']])->assertOk();

        DB::table('articles')->where('id', $id)->update(['cost_price_cents' => 1400, 'sale_price_cents' => 2100]);
        $this->putJson("/api/articles/{$id}", [...$input, 'name' => 'Sproeier 101', 'loaded' => $loaded])->assertStatus(409)->assertJsonPath('code', 'changed');
        $this->getJson("/api/articles/{$id}")->assertJsonPath('cost_price_cents', 1400)->assertJsonPath('sale_price_cents', 2100)->assertJsonPath('name', 'Sproeier 100');

        $fresh = [...$loaded, 'cost_price_cents' => 1400, 'sale_price_cents' => 2100];
        $this->putJson("/api/articles/{$id}/shipping", ['units' => [['packaging_code' => null, 'shape' => 'doos', 'length_mm' => 100, 'width_mm' => 100, 'height_mm' => 100, 'weight_grams' => 25000]]])->assertOk();
        $this->putJson("/api/articles/{$id}", [...$input, 'cost_price_cents' => 1400, 'sale_price_cents' => 2100, 'loaded' => $fresh])->assertStatus(409);
        $this->putJson("/api/articles/{$id}", [...$input, 'cost_price_cents' => 1400, 'sale_price_cents' => 2100, 'weight_grams' => 25000, 'loaded' => [...$fresh, 'weight_grams' => 25000]])
            ->assertOk()->assertJsonPath('weight_grams', 25000)->assertJsonPath('sale_price_cents', 2100);
        $this->putJson("/api/articles/{$id}", [...$input, 'loaded' => ['name' => 'x']])->assertUnprocessable();
    }

    public function test_without_the_right_for_prices_a_changed_price_does_not_block_the_save(): void
    {
        // Melding: TAK-0525 (D-030): the page of such a user does not know the prices and never writes them.
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput())->assertCreated());
        $this->actingAs(User::factory()->withRights('artikelen.volledig')->create());

        $this->putJson("/api/articles/{$id}", $this->articleInput(['name' => 'Nieuwe naam', 'loaded' => ['cost_price_cents' => null, 'sale_price_cents' => null, 'weight_grams' => null]]))
            ->assertOk()->assertJsonPath('name', 'Nieuwe naam');
        $this->assertSame(1000, Article::query()->whereKey($id)->value('cost_price_cents'));
    }

    public function test_specifications_and_options_stay_when_the_form_does_not_send_them(): void
    {
        // Melding: TAK-0525 (D-030).
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput())->assertCreated()->assertJsonPath('specifications', []));
        DB::table('articles')->where('id', $id)->update(['specifications' => json_encode([['name' => 'Druk', 'value' => '6 bar']])]);

        $this->putJson("/api/articles/{$id}", $this->articleInput())->assertOk()->assertJsonPath('specifications.0.value', '6 bar');
        $this->putJson("/api/articles/{$id}", $this->articleInput(['specifications' => []]))->assertOk()->assertJsonPath('specifications', []);
    }

    public function test_a_new_article_gets_its_factor_price_while_it_is_still_an_archived_draft(): void
    {
        // Melding: TAK-0525 (D-029): the screen makes the draft after the name; the price comes later.
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['cost_price_cents' => null, 'sale_price_cents' => null]))->assertCreated());
        $this->postJson("/api/articles/{$id}/archive")->assertOk();
        $this->putJson("/api/articles/{$id}", $this->articleInput(['cost_price_cents' => 1000, 'sale_price_cents' => null, 'price_mode' => 'factor', 'price_factor' => 1.5]))->assertOk();
        $this->postJson("/api/articles/{$id}/restore")->assertOk()->assertJsonPath('sale_price_cents', 1500);

        // The factor chosen before the draft was made: the draft has a price, the form still sends none.
        $factor = ['code' => 'FACTOR-2', 'price_mode' => 'factor', 'price_factor' => 1.5, 'sale_price_cents' => null];
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput([...$factor, 'cost_price_cents' => 100]))->assertCreated()->assertJsonPath('sale_price_cents', 150));
        $this->postJson("/api/articles/{$id}/archive")->assertOk();
        $this->putJson("/api/articles/{$id}", $this->articleInput([...$factor, 'cost_price_cents' => 1000]))->assertOk()->assertJsonPath('sale_price_cents', 1500);
    }

    public function test_a_upc_is_found_with_and_without_the_zero_in_front(): void
    {
        // Melding: TAK-0525 (D-106): labels and many scanners give the 12 digits as 13.
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/articles', $this->articleInput(['code' => 'UPC-12', 'ean' => '036000291452']))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'UPC-13', 'ean' => '0042100005264']))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'UPC-X', 'ean' => '0036000291452']))->assertUnprocessable()->assertJsonValidationErrors('ean');
        DB::table('articles')->update(['stock_managed' => true]);

        foreach (['UPC-12' => ['036000291452', '0036000291452'], 'UPC-13' => ['042100005264', '0042100005264']] as $code => $scans) {
            foreach ($scans as $scan) {
                $this->getJson('/api/articles?q='.$scan)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', $code);
                $this->getJson('/api/stock?q='.$scan)->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.code', $code);
                $this->getJson('/api/orderpick/receipts/direct/article?code='.$scan)->assertOk()->assertJsonPath('article.code', $code);
                $this->assertCount(1, app(ArticleDirectory::class)->idsByEan($scan));
            }
        }
    }

    public function test_an_article_with_small_letters_in_its_code_is_found_by_its_code(): void
    {
        // Melding: TAK-0525 (D-107).
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/articles', $this->articleInput(['code' => 'Slang-16']))->assertCreated();

        foreach (['SLANG-16', 'Slang-16', 'slang-16'] as $code) {
            $this->assertSame(['Slang-16'], array_column(app(ArticleDirectory::class)->orderable(codes: [$code]), 'code'));
        }
    }

    public function test_the_supplier_filter_finds_groups_through_their_sub_articles(): void
    {
        // Melding: TAK-0525 (D-141): most supplier links are on sub-articles.
        $this->actingAs(User::factory()->admin()->create());
        $supplier = $this->supplier();
        $ids = [];
        foreach (['GRP-1', 'GRP-1.20', 'GRP-1.25', 'LOS-1', 'LOS-2'] as $code) {
            $ids[$code] = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code]))->assertCreated());
        }
        DB::table('articles')->where('id', $ids['GRP-1'])->update(['is_group' => true]);
        DB::table('articles')->whereIn('id', [$ids['GRP-1.20'], $ids['GRP-1.25']])->update(['group_id' => $ids['GRP-1']]);
        foreach (['GRP-1.20', 'LOS-1'] as $code) {
            $this->putJson("/api/articles/{$ids[$code]}/suppliers", ['suppliers' => [['supplier_id' => $supplier->id, 'preferred' => true]]])->assertOk();
        }

        $codes = function (string $url): array {
            $data = $this->getJson($url)->assertOk()->json('data');
            $this->assertIsArray($data);

            return array_column($data, 'code');
        };
        $this->assertSame(['GRP-1', 'LOS-1'], $codes("/api/articles?grouped=1&supplier={$supplier->id}"));
        $this->assertSame(['GRP-1'], $codes("/api/articles?grouped=1&q=GRP&supplier={$supplier->id}"));
        // For a bulk action: exactly the articles of the supplier.
        $this->assertSame(['GRP-1.20', 'LOS-1'], $codes("/api/articles/ids?supplier={$supplier->id}"));
    }
}
