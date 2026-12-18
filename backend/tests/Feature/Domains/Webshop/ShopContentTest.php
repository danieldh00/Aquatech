<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\Content\ShopImage;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Beheer > Webshop-inhoud and the content the shop reads (ADR 0138): draft, publish, discard and revert of blocks,
 * menu tree and pages, the pictures, and the shop feed with the shop key.
 */
final class ShopContentTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAACXBIWXMAAA7EAAAOxAGVKw4bAAAAFklEQVQImWM0TpvJwMDAxMDAwMDAAAAOHAE29GR5owAAAABJRU5ErkJggg==';

    public function test_only_beheer_reads_and_changes_the_content(): void
    {
        $this->getJson('/api/webshop/content')->assertUnauthorized();
        $this->putJson('/api/webshop/content/site', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/content')->assertForbidden();
        $this->putJson('/api/webshop/content/pages/over-ons', ['title' => 'X'])->assertForbidden();
        $this->post('/api/webshop/content/images', ['image' => $this->png()], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_blocks_go_from_draft_to_published_and_back(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $headers = $this->shopHeaders();
        $empty = $this->getJson('/api/webshop/content')->assertOk()
            ->assertJsonPath('site.is_default', true)->assertJsonPath('site.has_draft', false)->assertJsonPath('pages', []);
        $this->assertNotEmpty($empty->json('defaults.site.hero.image'));
        $this->assertContains('hero-tuin.jpg', (array) $empty->json('assets'));
        $this->getJson('/api/shop/content', $headers)->assertOk()->assertExactJson([
            'site' => null, 'menu' => null, 'pages' => [], 'features' => ['planner' => true, 'analytics' => false, 'clarity' => false],
            'measurement' => ['analytics_id' => null, 'clarity_id' => null],
        ]);

        $this->putJson('/api/webshop/content/site', ['notice' => ['text' => 'Zomeractie', 'color' => 'green']])->assertOk()
            ->assertJsonPath('site.has_draft', true)->assertJsonPath('site.draft.notice.text', 'Zomeractie')->assertJsonPath('site.is_default', true);
        $this->getJson('/api/shop/content', $headers)->assertJsonPath('site', null);
        $this->getJson('/api/shop/content?preview=1', $headers)->assertJsonPath('site.notice.text', 'Zomeractie');

        $this->postJson('/api/webshop/content/site/publish')->assertOk()->assertJsonPath('site.has_draft', false)->assertJsonPath('site.can_revert', false);
        $this->getJson('/api/shop/content', $headers)->assertJsonPath('site.notice.text', 'Zomeractie')->assertJsonPath('site.notice.color', 'green');

        // A second version: missing fields keep the published value; revert brings the first back.
        $this->putJson('/api/webshop/content/site', ['quote' => ['text' => 'Nieuw citaat']])->assertJsonPath('site.draft.notice.text', 'Zomeractie');
        $this->postJson('/api/webshop/content/site/publish')->assertJsonPath('site.can_revert', true);
        $this->postJson('/api/webshop/content/site/revert')->assertOk();
        $this->getJson('/api/shop/content', $headers)->assertJsonPath('site.quote.text', fn (mixed $text): bool => $text !== 'Nieuw citaat');
        $this->postJson('/api/webshop/content/site/publish')->assertStatus(409)->assertJsonPath('error', 'no_draft');
        $this->postJson('/api/webshop/content/site/unknown')->assertNotFound();

        $this->assertSame(2, DB::table('audit_log')->where('event', 'webshop.content_published')->count());
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.content_reverted')->count());
    }

    public function test_pages_are_cleaned_listed_and_removed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $headers = $this->shopHeaders();

        $this->putJson('/api/webshop/content/pages/X', ['title' => 'Te kort'])->assertUnprocessable()->assertJsonPath('error', 'invalid_slug');
        $this->putJson('/api/webshop/content/pages/over-ons', ['title' => ''])->assertUnprocessable()->assertJsonValidationErrors('title');
        $this->putJson('/api/webshop/content/pages/over-ons', [
            'title' => 'Over ons', 'order' => 5, 'menu' => true,
            'blocks' => [['type' => 'text', 'html' => '<h1>Wie</h1><p onmouseover="x()">Wij<script>steal()</script></p><a href="javascript:x">x</a>']],
        ])->assertOk()->assertJsonPath('pages.0.slug', 'over-ons')->assertJsonPath('pages.0.draft.blocks.0.html', '<h2>Wie</h2><p>Wij</p>x');

        // A page that was never published disappears when its draft is discarded.
        $this->putJson('/api/webshop/content/pages/tijdelijk', ['title' => 'Tijdelijk', 'body' => '<p>Even</p>'])->assertOk()->assertJsonCount(2, 'pages');
        $this->postJson('/api/webshop/content/pages/tijdelijk/discard')->assertOk()->assertJsonCount(1, 'pages');

        $this->postJson('/api/webshop/content/pages/over-ons/publish')->assertOk();
        $this->putJson('/api/webshop/content/pages/voorwaarden', ['title' => 'Voorwaarden', 'order' => 1, 'body' => '<p>Regels</p>'])->assertOk();
        $this->postJson('/api/webshop/content/pages/voorwaarden/publish')->assertOk();
        $this->getJson('/api/shop/content', $headers)->assertJsonPath('pages.0.slug', 'voorwaarden')->assertJsonPath('pages.1.slug', 'over-ons')
            ->assertJsonPath('pages.1.menu', true);

        $this->deleteJson('/api/webshop/content/pages/over-ons')->assertOk()->assertJsonCount(1, 'pages');
        $this->deleteJson('/api/webshop/content/pages/over-ons')->assertNotFound();
        $this->postJson('/api/webshop/content/pages/bestaat-niet/publish')->assertStatus(409)->assertJsonPath('error', 'no_draft');
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.page_deleted')->count());
    }

    public function test_menu_tree_is_saved_strictly(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/content/menu', [])->assertUnprocessable()->assertJsonValidationErrors('roots');
        $this->putJson('/api/webshop/content/menu', ['roots' => [['group' => 'elektra', 'name' => 'Elektra', 'children' => [['name' => '']]]]])
            ->assertUnprocessable()->assertJsonPath('error', 'invalid_name');

        $saved = $this->putJson('/api/webshop/content/menu', ['roots' => [['group' => 'elektra', 'name' => 'Stroom', 'slug' => 'elektra', 'children' => [['name' => 'Kabels']]]]])
            ->assertOk()->assertJsonPath('menu.has_draft', true);
        $saved->assertJsonCount(4, 'menu.draft.roots')->assertJsonPath('menu.draft.roots.1.name', 'Stroom')->assertJsonPath('menu.draft.roots.1.children.0.slug', 'kabels');
        $this->postJson('/api/webshop/content/menu/publish')->assertOk()->assertJsonPath('menu.is_default', false);
        $this->getJson('/api/shop/content', $this->shopHeaders())->assertJsonPath('menu.roots.1.name', 'Stroom');
    }

    public function test_the_shop_reads_content_only_with_its_key_and_sees_drafts_only_in_preview(): void
    {
        $this->getJson('/api/shop/content')->assertUnauthorized();
        $this->getJson('/api/shop/content', ['Authorization' => 'Bearer shp_wrong'])->assertUnauthorized();
        $this->getJson('/api/shop/content/images/'.'33333333-3333-4333-8333-333333333333')->assertUnauthorized();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/content/pages/klantenservice', ['title' => 'Klantenservice', 'blocks' => [['type' => 'text', 'html' => '<p>Bel ons.</p>']]])->assertOk();
        $headers = $this->shopHeaders();
        $this->getJson('/api/shop/content', $headers)->assertOk()->assertJsonCount(0, 'pages');
        $this->getJson('/api/shop/content?preview=1', $headers)->assertOk()->assertJsonPath('pages.0.title', 'Klantenservice');
    }

    public function test_categories_the_tree_does_not_place_are_listed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $loose = $this->category('Zwembadtechniek');
        $this->shopArticle('ZW.1', 1000, ['category_id' => $loose->id]);
        $this->shopArticle('ZW.2', 1000, ['category_id' => $this->category('Filters', $loose)->id]);
        $this->shopArticle('ZW.3', 1000, ['category_id' => $loose->id], published: false);
        $this->shopArticle('KB.1', 1000, ['category_id' => $this->category('Kabels')->id]);
        $this->shopArticle('OUD.1', 1000, [], ['legacy_category_names' => ['Tuinverlichting']]);

        $this->getJson('/api/webshop/content')->assertOk()
            ->assertJsonPath('unplaced', [
                ['name' => 'Filters', 'count' => 1, 'group' => null],
                ['name' => 'Kabels', 'count' => 1, 'group' => null],
                ['name' => 'Tuinverlichting', 'count' => 1, 'group' => null],
                ['name' => 'Zwembadtechniek', 'count' => 1, 'group' => null],
            ]);

        // Once the tree has a node for them, the products are placed (also via the parent category).
        $this->putJson('/api/webshop/content/menu', ['roots' => [['group' => 'elektra', 'name' => 'Elektra', 'slug' => 'elektra', 'children' => [
            ['name' => 'Zwembad', 'match' => ['Zwembadtechniek']], ['name' => 'Kabels'],
        ]]]])->assertOk();
        $this->getJson('/api/webshop/content')->assertJsonPath('unplaced', [['name' => 'Tuinverlichting', 'count' => 1, 'group' => null]]);
    }

    public function test_unplaced_categories_count_only_this_organisation_and_a_heading_name_stays_loose(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $foreign = $this->category('Vreemde categorie');
        $article = $this->shopArticle('VR.1', 1000, ['category_id' => $foreign->id]);
        $this->shopArticle('VR.2', 1000, [], ['legacy_category_names' => ['Vreemd oud']]);
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('item_categories')->where('id', $foreign->id)->update(['tenant_id' => $other]);
        DB::table($article->getTable())->update(['tenant_id' => $other]);
        DB::table('shop_article_terms')->update(['tenant_id' => $other]);

        // A category with the name of a heading only: the shop keeps it loose under that heading.
        $this->putJson('/api/webshop/content/menu', ['roots' => [['group' => 'elektra', 'name' => 'Elektra', 'slug' => 'elektra', 'children' => []]]])->assertOk();
        $this->shopArticle('EL.1', 1000, ['category_id' => $this->category('Elektra')->id]);

        $this->getJson('/api/webshop/content')->assertOk()->assertJsonPath('unplaced', [['name' => 'Elektra', 'count' => 1, 'group' => 'elektra']]);
    }

    public function test_pictures_are_checked_encrypted_and_kept_while_used(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->upload(null)->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->upload(UploadedFile::fake()->createWithContent('x.png', '<svg onload="x()"></svg>'))->assertUnprocessable()->assertJsonPath('error', 'invalid_image');
        $this->upload(UploadedFile::fake()->createWithContent('groot.png', str_repeat('a', 4 * 1024 * 1024 + 1)))->assertStatus(413)->assertJsonPath('error', 'too_large');

        $created = $this->upload($this->png('tuin.png'))
            ->assertCreated()->assertJsonPath('image.name', 'tuin.png')->assertJsonPath('image.mime', 'image/png')->assertJsonCount(1, 'images');
        $id = $created->json('image.id');
        $this->assertIsString($id);
        $stored = ShopImage::query()->sole();
        $this->assertStringNotContainsString(substr(self::PNG, 0, 20), $stored->data, 'stored encrypted');

        $this->get("/api/webshop/content/images/{$id}")->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->get("/api/shop/content/images/{$id}", $this->shopHeaders())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get("/api/shop/content/images/{$id}")->assertUnauthorized();

        $this->putJson('/api/webshop/content/pages/fotos', ['title' => 'Foto\'s', 'blocks' => [['type' => 'text', 'html' => '<img src="media:'.$id.'" alt="Tuin">']]])->assertOk();
        $this->deleteJson("/api/webshop/content/images/{$id}")->assertStatus(409)->assertJsonPath('error', 'in_use');
        $this->deleteJson('/api/webshop/content/pages/fotos')->assertOk();
        $this->deleteJson("/api/webshop/content/images/{$id}")->assertOk()->assertJsonCount(0, 'images');
        $this->deleteJson("/api/webshop/content/images/{$id}")->assertNotFound();
    }

    public function test_content_of_another_organisation_stays_out_of_sight(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->upload($this->png())->assertCreated()->json('image.id');
        $this->assertIsString($id);
        $this->putJson('/api/webshop/content/pages/over-ons', ['title' => 'Over ons'])->assertOk();
        $other = Tenant::query()->create(['name' => 'Andere organisatie'])->id;
        DB::table('shop_images')->update(['tenant_id' => $other]);
        DB::table('shop_content')->update(['tenant_id' => $other]);

        $this->getJson('/api/webshop/content')->assertJsonPath('pages', [])->assertJsonPath('images', []);
        $this->get("/api/webshop/content/images/{$id}")->assertNotFound();
        $this->deleteJson("/api/webshop/content/images/{$id}")->assertNotFound();
        $this->postJson('/api/webshop/content/pages/over-ons/publish')->assertStatus(409);
        $this->deleteJson('/api/webshop/content/pages/over-ons')->assertNotFound();
        $this->get("/api/shop/content/images/{$id}", $this->shopHeaders())->assertNotFound();
    }

    private function png(string $name = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, (string) base64_decode(self::PNG));
    }

    /** @return TestResponse<Response> */
    private function upload(?UploadedFile $file): TestResponse
    {
        return $this->post('/api/webshop/content/images', $file === null ? [] : ['image' => $file], ['Accept' => 'application/json']);
    }

    public function test_the_feed_carries_the_shop_switches_of_beheer_modules(): void
    {
        app(Modules::class)->update(['webshop-planner' => false, 'webshop-analytics' => true, 'webshop-clarity' => true]);

        $this->getJson('/api/shop/content', $this->shopHeaders())->assertOk()
            ->assertJsonPath('features', ['planner' => false, 'analytics' => true, 'clarity' => true]);
    }
}
