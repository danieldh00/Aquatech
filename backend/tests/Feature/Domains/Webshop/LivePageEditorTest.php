<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Storefront\Models\BlockModels;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The live page editor (ADR 0177, Melding: TAK-0457): the start page as blocks, the preview of a page that is being edited,
 * the article picker, and the take-over of the old start page.
 */
final class LivePageEditorTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string BASE = '/api/webshop/content';

    public function test_only_staff_with_the_webshop_right_use_the_editor(): void
    {
        $home = ['blocks' => [['type' => 'planner']]];
        $preview = ['part' => 'home', 'fields' => $home];
        $this->putJson(self::BASE.'/home', $home)->assertUnauthorized();
        $this->postJson(self::BASE.'/preview', $preview)->assertUnauthorized();
        $this->getJson(self::BASE.'/products?q=')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson(self::BASE.'/home', $home)->assertForbidden();
        $this->postJson(self::BASE.'/home/publish')->assertForbidden();
        $this->postJson(self::BASE.'/preview', $preview)->assertForbidden();
        $this->getJson(self::BASE.'/products?q=')->assertForbidden();
    }

    public function test_the_start_page_goes_from_draft_to_published_and_back(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $view = $this->getJson(self::BASE)->assertOk()->assertJsonPath('home.is_default', true)->assertJsonPath('home.has_draft', false);
        $view->assertJsonPath('defaults.home.blocks.0.type', 'hero')->assertJsonPath('defaults.home.blocks.1.type', 'assortment');

        $this->putJson(self::BASE.'/home', [])->assertUnprocessable()->assertJsonValidationErrors('blocks');
        $first = ['seoTitle' => 'Mijn shop', 'description' => 'Alles voor de tuin', 'blocks' => [['type' => 'quote', 'text' => 'Eerst'], ['type' => 'hero', 'title' => 'Welkom']]];
        $this->putJson(self::BASE.'/home', $first)->assertOk()
            ->assertJsonPath('home.has_draft', true)->assertJsonPath('home.draft.blocks.0.type', 'quote')->assertJsonPath('home.draft.seoTitle', 'Mijn shop');
        $this->getJson('/api/shop/content')->assertJsonPath('home', null);
        $this->getJson('/api/shop/content?preview=1')->assertJsonPath('home.blocks.1.title', 'Welkom');

        $this->postJson(self::BASE.'/home/publish')->assertOk()->assertJsonPath('home.has_draft', false)->assertJsonPath('home.is_default', false);
        $this->getJson('/api/shop/content')->assertJsonPath('home.blocks.0.text', 'Eerst');
        $this->putJson(self::BASE.'/home', ['blocks' => [['type' => 'planner']]])->assertOk();
        $this->postJson(self::BASE.'/home/discard')->assertOk()->assertJsonPath('home.has_draft', false);
        $this->putJson(self::BASE.'/home', ['blocks' => [['type' => 'planner']]])->assertOk();
        $this->postJson(self::BASE.'/home/publish')->assertOk()->assertJsonPath('home.can_revert', true);
        $this->postJson(self::BASE.'/home/revert')->assertOk();
        $this->getJson('/api/shop/content')->assertJsonPath('home.blocks.0.text', 'Eerst');
    }

    public function test_saving_every_few_seconds_gives_one_line_in_the_audit_log(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['A', 'B', 'C'] as $text) {
            $this->putJson(self::BASE.'/home', ['blocks' => [['type' => 'quote', 'text' => $text]]])->assertOk();
        }

        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.content_saved')->count());
    }

    public function test_a_page_that_someone_else_changed_is_not_overwritten(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $seen = $this->putJson(self::BASE.'/pages/advies', ['title' => 'Advies', 'blocks' => []])->assertOk()->json('pages.0.updated_at');
        $this->travel(5)->seconds();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson(self::BASE.'/pages/advies', ['title' => 'Van een ander', 'blocks' => [], 'seen' => $seen])->assertOk();

        $this->travel(5)->seconds();
        $this->putJson(self::BASE.'/pages/advies', ['title' => 'Oud scherm', 'blocks' => [], 'seen' => $seen])->assertStatus(409)->assertJsonPath('error', 'changed_elsewhere');
        $this->getJson(self::BASE)->assertJsonPath('pages.0.draft.title', 'Van een ander');
        // Without `seen` the sender knows and wants to overwrite.
        $this->putJson(self::BASE.'/pages/advies', ['title' => 'Toch mijn tekst', 'blocks' => []])->assertOk()->assertJsonPath('pages.0.draft.title', 'Toch mijn tekst');
    }

    public function test_the_preview_draws_every_block_that_was_sent_and_stores_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->shopArticle('DS.16', 1000);
        $blocks = [
            ['type' => 'hero', 'title' => 'Welkom', 'image' => ''],
            ['type' => 'text', 'html' => ''],
            ['type' => 'products', 'mode' => 'codes', 'codes' => ['DS.16', 'WEG.1']],
            ['type' => 'quote', 'text' => 'Goed werk', 'look' => ['pc' => false, 'phone' => false]],
        ];

        $answer = $this->postJson(self::BASE.'/preview', ['part' => 'home', 'fields' => ['blocks' => $blocks]])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('component', 'home')->assertJsonPath('model.root', '/')->assertJsonCount(4, 'model.page.blocks')
            ->assertJsonPath('model.page.blocks.0.main', true)
            ->assertJsonPath('model.page.blocks.1.type', 'empty')->assertJsonPath('model.page.blocks.1.of', 'text')
            ->assertJsonPath('model.page.blocks.2.cards.0.code', 'DS.16')
            ->assertJsonPath('model.page.blocks.3.look', ['pc' => false, 'phone' => false]);
        $this->assertStringNotContainsString('purchase', (string) $answer->getContent());

        $this->postJson(self::BASE.'/preview', ['part' => 'page', 'slug' => 'advies', 'fields' => ['title' => 'Advies', 'type' => 'landing', 'blocks' => $blocks]])->assertOk()
            ->assertJsonPath('component', 'cms')->assertJsonPath('model.page.kind', 'landing')->assertJsonPath('model.page.titleInHero', true)->assertJsonCount(4, 'model.page.blocks');
        $columns = ['type' => 'columns', 'items' => [['title' => 'Een'], ['title' => '', 'text' => ''], ['title' => 'Drie']]];
        $this->postJson(self::BASE.'/preview', ['part' => 'home', 'fields' => ['blocks' => [$columns]]])->assertOk()
            ->assertJsonCount(2, 'model.page.blocks.0.items')->assertJsonPath('model.page.blocks.0.at', [0, 2]);
        $this->postJson(self::BASE.'/preview', ['part' => 'page', 'slug' => 'nieuw', 'fields' => ['blocks' => []]])->assertOk()->assertJsonPath('model.page.kind', 'content');
        $this->assertSame(0, DB::table('shop_content')->count());
    }

    public function test_the_preview_refuses_what_it_cannot_read(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson(self::BASE.'/preview', [])->assertUnprocessable()->assertJsonValidationErrors(['part', 'fields']);
        $this->postJson(self::BASE.'/preview', ['part' => 'page', 'fields' => ['blocks' => []]])->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson(self::BASE.'/preview', ['part' => 'home', 'fields' => ['blocks' => array_fill(0, 41, ['type' => 'planner'])]])
            ->assertUnprocessable()->assertJsonPath('error', 'too_many_blocks');
    }

    public function test_articles_are_found_by_name_or_code_and_only_from_the_own_shop(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->shopArticle('DS.16', 1000, ['name' => 'Druppelslang 16 mm']);
        $this->shopArticle('DS.20', 2000, ['name' => 'Druppelslang 20 mm']);
        $this->shopArticle('GEHEIM', 100, ['name' => 'Druppelslang intern'], published: false);

        $this->getJson(self::BASE.'/products?q=20+druppel')->assertOk()
            ->assertExactJson(['products' => [['code' => 'DS.20', 'name' => 'Druppelslang 20 mm', 'image' => '', 'price' => 24.2]]]);
        $this->getJson(self::BASE.'/products?q=')->assertOk()->assertJsonCount(2, 'products');
        $this->getJson(self::BASE.'/products?codes[]=DS.20&codes[]=ONBEKEND&codes[]=DS.16')->assertOk()
            ->assertJsonPath('products.0.code', 'DS.20')->assertJsonPath('products.1.code', 'DS.16')->assertJsonCount(2, 'products');
        $this->getJson(self::BASE.'/products?q='.str_repeat('a', 200))->assertUnprocessable();
    }

    public function test_the_shop_draws_a_hidden_block_nowhere(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson(self::BASE.'/pages/advies', ['title' => 'Advies', 'blocks' => [
            ['type' => 'text', 'html' => '<p>Zichtbaar</p>'], ['type' => 'text', 'html' => '<p>Verborgen</p>', 'look' => ['pc' => false, 'phone' => false]],
        ]])->assertOk();

        $draft = DB::table('shop_content')->where('key', 'page:advies')->value('draft');
        $this->assertStringContainsString('Verborgen', is_string($draft) ? $draft : '');
        $blocks = BlockModels::visible([['type' => 'quote', 'look' => ['pc' => false, 'phone' => false]], ['type' => 'quote', 'look' => ['pc' => false]]]);
        $this->assertCount(1, $blocks);
    }

    public function test_the_old_start_page_is_taken_over_per_organisation(): void
    {
        $own = Tenant::query()->create(['name' => 'Eigen startpagina'])->id;
        $drafts = Tenant::query()->create(['name' => 'Met concept'])->id;
        $bar = Tenant::query()->create(['name' => 'Alleen mededeling'])->id;
        $migration = require database_path('migrations/0668_move_start_page_to_blocks.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));
        $migration->down();
        $this->storeSite($own, ['hero' => ['title' => 'Eigen kop'], 'quote' => ['enabled' => false, 'text' => 'Stil']], null, ['hero' => ['title' => 'Oude kop']]);
        $this->storeSite($drafts, ['hero' => ['title' => 'Live']], ['hero' => ['title' => 'Concept']], null);
        $this->storeSite($bar, null, ['notice' => ['text' => 'Gesloten']], null);
        $before = DB::table('shop_content')->where('key', 'site')->orderBy('tenant_id')->get()->toJson();

        $migration->up();

        $this->assertSame($before, DB::table('shop_content')->where('key', 'site')->orderBy('tenant_id')->get()->toJson());
        $this->assertSame('Eigen kop', $this->home($own, 'published', 'blocks.0.title'));
        $this->assertSame('Oude kop', $this->home($own, 'previous', 'blocks.0.title'));
        $this->assertNull($this->home($own, 'draft', 'blocks'));
        $this->assertContainsEquals(['type' => 'quote', 'text' => 'Stil', 'look' => ['pc' => false, 'phone' => false]], (array) $this->home($own, 'published', 'blocks'));
        $this->assertSame(['Live', 'Concept'], [$this->home($drafts, 'published', 'blocks.0.title'), $this->home($drafts, 'draft', 'blocks.0.title')]);
        // Only the notice bar was changed there: the start page is still the default one, so there is nothing to take over.
        $this->assertFalse(DB::table('shop_content')->where('tenant_id', $bar)->where('key', 'home')->exists());
        $this->assertSame(2, DB::table('shop_content')->where('key', 'home')->count());

        $migration->down();
        $this->assertSame(0, DB::table('shop_content')->where('key', 'home')->count());
        $migration->up();
    }

    /**
     * @param  array<string, mixed>|null  $published
     * @param  array<string, mixed>|null  $draft
     * @param  array<string, mixed>|null  $previous
     */
    private function storeSite(string $tenantId, ?array $published, ?array $draft, ?array $previous): void
    {
        $json = static fn (?array $value): ?string => $value === null ? null : (string) json_encode($value);
        DB::table('shop_content')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $tenantId, 'key' => 'site', 'published' => $json($published), 'draft' => $json($draft), 'previous' => $json($previous), 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A value of the taken-over start page. */
    private function home(string $tenantId, string $version, string $path): mixed
    {
        $value = DB::table('shop_content')->where('tenant_id', $tenantId)->where('key', 'home')->value($version);

        return data_get(json_decode(is_string($value) ? $value : 'null', true), $path);
    }
}
