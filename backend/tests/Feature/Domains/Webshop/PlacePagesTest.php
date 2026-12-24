<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Storefront\Catalogue\ShopSeoFiles;
use App\Domains\Webshop\Storefront\Models\PlacePages;
use App\Domains\Webshop\Storefront\Models\ShopLayout;
use App\Domains\Webshop\Storefront\Models\ShopPublicContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/** Place pages from one template (ADR 0178): adding and publishing several at once, and what search engines may show. */
final class PlacePagesTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    private const string TEMPLATE = '/api/webshop/content/pages/'.ContentSanitizer::TEMPLATE_SLUG;

    public function test_only_who_may_change_the_content_adds_and_publishes_places(): void
    {
        $this->postJson('/api/webshop/content/places', ['names' => ['Rhenen']])->assertUnauthorized();
        $this->postJson('/api/webshop/content/places/publish', ['places' => [['slug' => 'rhenen', 'seen' => null]]])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/webshop/content/places', ['names' => ['Rhenen']])->assertForbidden();
        $this->postJson('/api/webshop/content/places/publish', ['places' => [['slug' => 'rhenen', 'seen' => null]]])->assertForbidden();
    }

    public function test_a_list_of_names_gives_drafts_and_reports_what_was_skipped(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/content/pages/doorn', ['title' => 'Doorn', 'blocks' => []])->assertOk();

        $this->postJson('/api/webshop/content/places', ['names' => []])->assertUnprocessable();
        $answer = $this->postJson('/api/webshop/content/places', ['names' => ['Rhenen', "'s-Hertogenbosch", 'Rhenen', 'Doorn', 'Ee']])->assertOk()
            ->assertJsonPath('added', 2)
            ->assertJsonPath('skipped', [['name' => 'Ee', 'reason' => 'invalid'], ['name' => 'Doorn', 'reason' => 'exists']]);
        $this->assertSame(['doorn', 'rhenen', 's-hertogenbosch'], $answer->json('view.pages.*.slug'));
        $answer->assertJsonPath('view.pages.1.draft.type', 'plaats')->assertJsonPath('view.pages.1.google', 'short')->assertJsonPath('view.pages.0.google', null);
        $this->assertSame([], app(ShopPublicContent::class)->published()['pages'], 'A draft is not in the shop.');

        // Only places are published in one go, and only those with a draft.
        $this->publish(['rhenen', 'doorn', 'onbekend'])->assertOk()->assertJsonPath('published', 1);
        $this->publish(['rhenen'])->assertOk()->assertJsonPath('published', 0);
    }

    public function test_a_draft_that_changed_since_the_list_was_loaded_does_not_go_live(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/content/places', ['names' => ['Rhenen', 'Doorn']])->assertOk();
        $places = $this->known(['rhenen', 'doorn']);
        $this->travel(5)->seconds();
        $this->putJson('/api/webshop/content/pages/doorn', ['title' => 'Doorn', 'type' => 'plaats', 'blocks' => [['type' => 'text', 'html' => '<p>Half een</p>']]])->assertOk();

        $this->postJson('/api/webshop/content/places/publish', ['places' => $places])->assertOk()->assertJsonPath('published', 1)->assertJsonPath('newer', 1);
        $this->assertSame(['rhenen', ContentSanitizer::TEMPLATE_SLUG], array_column(app(ShopPublicContent::class)->published()['pages'], 'slug'));
        $this->postJson('/api/webshop/content/places/publish', ['places' => [['slug' => 'doorn']]])->assertUnprocessable();
    }

    public function test_every_place_follows_the_template(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/content/places', ['names' => ['Rhenen', 'Doorn & Co']])->assertOk();
        $this->publish(['rhenen', 'doorn-en-co'])->assertJsonPath('published', 2);
        // Without an own template the standard one is used.
        $page = $this->previewed('rhenen', []);
        $this->assertSame('Beregening in Rhenen', data_get($page, 'page.title'));
        $text = data_get($page, 'page.before.0.html');
        $this->assertIsString($text);
        $this->assertStringContainsString('je tuin in Rhenen', $text);

        $blocks = [['type' => 'text', 'html' => '<p>Boven {plaats}</p>'], ['type' => 'place-text'], ['type' => 'cta', 'title' => 'Vragen in {plaats}?', 'text' => '', 'button' => 'Contact', 'link' => 'contact/']];
        $this->putJson(self::TEMPLATE, ['title' => 'Sproeien in {plaats}', 'type' => 'sjabloon', 'seoTitle' => 'Sproeien {plaats}', 'blocks' => $blocks, 'column' => 'over-ons'])->assertOk();
        $this->postJson(self::TEMPLATE.'/publish')->assertOk();

        $own = [['type' => 'text', 'html' => '<p>Zandgrond.</p>']];
        $page = $this->previewed('doorn-en-co', $own, 'Doorn & Co');
        $this->assertSame('Sproeien Doorn & Co', data_get($page, 'head.title'));
        $this->assertSame('Sproeien in Doorn & Co', data_get($page, 'page.title'));
        $this->assertSame('<p>Boven Doorn &amp; Co</p>', data_get($page, 'page.before.0.html'));
        $this->assertSame('<p>Zandgrond.</p>', data_get($page, 'page.blocks.0.html'));
        $this->assertSame('Vragen in Doorn & Co?', data_get($page, 'page.after.0.title'));

        // The template is no page of its own; it stands for the overview in the footer.
        $pages = app(ShopPublicContent::class)->published()['pages'];
        $this->assertContains(['path' => 'beregening/', 'label' => 'Beregening per plaats'], ShopLayout::footerColumns($pages, '2026-12-24')['over-ons']);
        $this->assertSame([], array_intersect(array_column(ShopSeoFiles::infoPages($pages, '2026-12-24'), 'slug'), ['rhenen', ContentSanitizer::TEMPLATE_SLUG]));
    }

    public function test_the_spot_for_the_own_text_only_exists_in_the_template(): void
    {
        $spot = [['type' => 'place-text'], ['type' => 'place-text']];
        $this->assertCount(1, (array) ContentSanitizer::page(ContentSanitizer::TEMPLATE_SLUG, ['title' => 'X', 'blocks' => $spot])['blocks']);
        $this->assertSame([], ContentSanitizer::page('rhenen', ['title' => 'X', 'type' => 'plaats', 'blocks' => $spot])['blocks']);
        $this->assertSame('informatie', ContentSanitizer::page('andere', ['title' => 'X', 'type' => 'sjabloon', 'blocks' => []])['type']);
    }

    public function test_search_engines_only_get_places_with_enough_own_text(): void
    {
        $words = static fn (string $word, int $count): string => implode(' ', array_map(static fn (int $number): string => $word.$number, range(1, $count)));
        $place = static fn (string $name, string $text): array => ContentSanitizer::page(ContentSanitizer::slugify($name), ['title' => $name, 'type' => 'plaats', 'blocks' => [['type' => 'text', 'html' => '<p>'.$text.'</p>']]]);
        $pages = [
            $place('Rhenen', $words('grond', 79)),
            $place('Doorn', $words('heuvel', 80)),
            $place('Ede', 'In Ede '.$words('zand', 90)),
            $place('Epe', 'In Epe '.$words('zand', 90)),
        ];
        $this->assertSame(['rhenen' => 'short', 'doorn' => 'ok', 'ede' => 'same', 'epe' => 'same'], PlacePages::states($pages));
        $this->assertSame(['beregening/', 'beregening/doorn/'], array_column(ShopSeoFiles::knowledgeEntries($pages, '2026-12-24'), 'path'));
        $this->assertSame([], ShopSeoFiles::knowledgeEntries([$pages[0]], '2026-12-24'));
    }

    /**
     * The places with the version that is stored now, as the list sends them.
     *
     * @param  list<string>  $slugs
     * @return list<array{slug: string, seen: mixed}>
     */
    private function known(array $slugs): array
    {
        /** @var list<array<string, mixed>> $pages */
        $pages = $this->getJson('/api/webshop/content')->assertOk()->json('pages');
        $versions = array_column($pages, 'updated_at', 'slug');

        return array_map(static fn (string $slug): array => ['slug' => $slug, 'seen' => $versions[$slug] ?? null], $slugs);
    }

    /**
     * Publishes places as they are stored now.
     *
     * @param  list<string>  $slugs
     * @return TestResponse<Response>
     */
    private function publish(array $slugs): TestResponse
    {
        return $this->postJson('/api/webshop/content/places/publish', ['places' => $this->known($slugs)]);
    }

    /**
     * The model of a place in the page editor.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>
     */
    private function previewed(string $slug, array $blocks, string $name = 'Rhenen'): array
    {
        /** @var array<string, mixed> */
        return $this->postJson('/api/webshop/content/preview', ['part' => 'page', 'slug' => $slug, 'fields' => ['title' => $name, 'type' => 'plaats', 'blocks' => $blocks]])->assertOk()->json('model');
    }
}
