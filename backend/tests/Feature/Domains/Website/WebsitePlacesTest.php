<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Locations\LocationCopies;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Pages\PageCache;
use App\Domains\Website\Seo\ContentPages;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Models\User;
use App\Support\Http\OwnThrottle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** Many location pages from one example, which start as drafts (Melding: TAK-0635). */
final class WebsitePlacesTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website';

    private Page $example;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
        $this->example = $this->page('hvtberegening_nunspeet');
    }

    public function test_the_screen_knows_the_place_of_every_example(): void
    {
        $places = array_column((array) $this->getJson(self::API.'/places')->assertOk()->assertJsonPath('max', 100)->json('examples'), 'place', 'value');
        $this->assertSame('Nunspeet', $places[$this->example->id] ?? null);
        $this->assertSame("'t Harde", $places[$this->page("hvtberegening_waterbron-laten-maken-'tharde")->id] ?? null);
        $this->assertSame("'t Harde", $places[$this->page("hvtberegening_'t harde")->id] ?? null);
        $this->assertGreaterThan(80, count(array_filter($places)));
    }

    public function test_checking_makes_nothing_and_tells_what_is_there_already(): void
    {
        $this->draft('Ermelo');
        $before = Page::withDrafts()->count();
        // De Bilt is in the address as "debilt", Maarsbergen has another kind of name and 't Harde a space in it.
        $places = "Putten\r\n\r\n  ermelo \nElburg\nPUTTEN\nde bilt\nMaarsbergen\n’t Harde\nNunspeet\n<script>\n".str_repeat('a', 61);
        $rows = (array) $this->send('/places/check', $places)->assertOk()->assertJsonPath('rows.0', ['place' => 'Putten', 'state' => 'new', 'address' => '/beregening/putten'])->json('rows');
        $this->assertSame(['new', 'draft', 'online', 'double', 'online', 'online', 'online', 'online', 'wrong', 'wrong'], array_column($rows, 'state'));
        $this->assertSame($before, Page::withDrafts()->count());
    }

    public function test_the_copy_is_the_same_page_with_another_place(): void
    {
        $this->example->update(['old_id' => 57, 'image3' => 'images/a.jpg', 'text5' => '<p>8072 GP Nunspeet</p>']);
        $before = $this->all();
        $this->send('/places', "Putten\n's-Graveland\nElburg")->assertCreated()->assertJsonCount(2, 'made');
        $this->assertSame($before, array_intersect_key($this->all(), $before), 'an existing page changed');

        $this->assertDatabaseHas('site_settings', ['name' => WebsiteImport::LOCK]);

        $copy = $this->page('hvtberegening_putten');
        $this->assertTrue($copy->is_draft);
        $this->assertSame('Aqua Tech Service uit Nunspeet uw totaalspecialist op het gebied van tuinberegening. Neem contact op voor meer informatie!', $copy->meta_description);
        $this->assertSame('<p>8072 GP Nunspeet</p>', $copy->text5);
        $own = ['id', 'old_id', 'created_at', 'updated_at', 'is_draft', 'name', 'meta_description', 'text5'];
        foreach (array_diff_key($this->example->refresh()->getAttributes(), array_flip($own)) as $field => $value) {
            $this->assertSame(is_string($value) ? str_replace('Nunspeet', 'Putten', $value) : $value, $copy->getAttribute($field), $field);
        }
        $this->assertSame("Beregening 's-Graveland", $this->page("hvtberegening_'s-graveland")->title);

        // Once more: everything is there now.
        $this->send('/places', "Putten\nputten")->assertCreated()->assertExactJson(['made' => []]);
    }

    public function test_a_page_of_the_page_builder_is_copied_as_visitors_see_it(): void
    {
        $blocks = [
            ['type' => 'hero', 'title' => 'Bron Nunspeet', 'html' => '<p>In Nunspeet, vanuit Nunspeet</p>', 'button' => 'Contact', 'link' => '/hvtberegening/Nunspeet', 'image' => 'images/Nunspeet.jpg', 'items' => []],
            ['type' => 'faq', 'title' => 'Vragen', 'items' => [['question' => 'Ook in Nunspeet?', 'answer' => 'Ja, Nunspeet']], 'look' => ['bg' => 'grijs']],
        ];
        PageLayout::query()->create(['page_id' => $this->example->id, 'published' => $blocks, 'draft' => [['type' => 'usps']], 'live' => true, 'version' => 1]);
        $draft = $this->draft('Putten');
        $layout = PageLayout::query()->where('page_id', $draft->id)->firstOrFail();
        $this->assertTrue($layout->live);
        $this->assertNull($layout->draft);
        $blocks[0] = [...$blocks[0], 'title' => 'Bron Putten', 'html' => '<p>In Putten, vanuit Nunspeet</p>'];
        $blocks[1]['items'] = [['question' => 'Ook in Putten?', 'answer' => 'Ja, Putten']];
        $this->assertEquals($blocks, $layout->published);

        $this->get($this->link($draft))->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page
            ->component('BuiltPage')->where('blocks.0.title', 'Bron Putten')->where('blocks.1.items.0.answer', 'Ja, Putten'));
        $this->preview('Ermelo')->assertOk()->assertJsonFragment(['label' => 'Paginabouwer, blok 2', 'segments' => [
            ['text' => 'Ook in ', 'kind' => ''], ['text' => 'Ermelo', 'kind' => 'new'], ['text' => '?', 'kind' => ''],
        ]]);

        // Off again in the page builder: then visitors see the ordinary page.
        PageLayout::query()->where('page_id', $this->example->id)->update(['live' => false]);
        $this->assertFalse(PageLayout::query()->where('page_id', $this->draft('Ermelo')->id)->exists());
    }

    public function test_the_preview_shows_every_replaced_place(): void
    {
        $this->preview("'t Loo")->assertOk()->assertJsonPath('texts.0', ['label' => 'Webadres', 'segments' => [
            ['text' => '/beregening/', 'kind' => ''], ['text' => 't-loo', 'kind' => 'new'],
        ]])->assertJsonFragment(['label' => 'Meta omschrijving', 'segments' => [
            ['text' => 'Aqua Tech Service uit ', 'kind' => ''], ['text' => 'Nunspeet', 'kind' => 'kept'],
            ['text' => ' uw totaalspecialist op het gebied van tuinberegening. Neem contact op voor meer informatie!', 'kind' => ''],
        ]]);
        $this->preview('<b>x</b>')->assertJsonValidationErrors('new');
    }

    public function test_a_draft_is_nowhere_on_the_site_without_its_link(): void
    {
        PageCache::store()->forever('mark', 'kept');
        $home = $this->siteWithout();
        $draft = $this->draft('Puttershoek');
        $this->assertSame('kept', PageCache::store()->get('mark'), 'a draft changes nothing for visitors');
        $this->assertSame($home, $this->siteWithout());
        // By its address, by a part of it, and in every way to write it.
        foreach (['puttershoek', 'Puttershoek', 'putters', '%25hoek', 'hvtberegening_puttershoek', 'putter_hoek'] as $address) {
            $this->get("/beregening/{$address}")->assertNotFound();
            $this->get("/hvtberegening/{$address}")->assertRedirect('/');
        }
        foreach (['/sitemap.xml', '/sitemap', '/'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('uttershoek');
        }

        $link = $this->link($draft);
        $this->get($link)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(static fn (AssertableInertia $page) => $page->component('LocationPage')->where('hero.title', 'Beregening Puttershoek'));
        $this->get("/concept/{$draft->id}")->assertForbidden();
        $this->get(str_replace($draft->id, $this->example->id, $link))->assertForbidden();
        $this->travel(61)->minutes();
        $this->get($link)->assertForbidden();
    }

    public function test_a_draft_can_be_changed_and_put_online(): void
    {
        $draft = $this->draft('Putten');
        $url = self::API."/content/paginas/{$draft->id}";
        $values = (array) $this->getJson($url)->assertOk()->json('values');
        $this->putJson($url, [...$values, 'title' => 'Eigen titel'])->assertOk();
        $this->assertTrue($draft->refresh()->is_draft);
        $link = $this->link($draft);

        $this->get('/sitemap.xml');
        $this->postJson(self::API.'/drafts/publish', ['ids' => [$draft->id]])->assertOk()->assertExactJson(['done' => 1, 'refused' => []]);
        $this->get('/beregening/putten')->assertOk()->assertInertia(static fn (AssertableInertia $page) => $page->where('hero.title', 'Eigen titel'));
        $this->get('/sitemap.xml')->assertSee('/beregening/putten<', false);
        $this->get($link)->assertNotFound();
    }

    public function test_putting_many_online_never_takes_the_address_of_a_page(): void
    {
        $taken = $this->draft('Putten');
        $ids = [$taken->id, $this->draft('Ermelo')->id];
        // Somebody made this page by hand in the meantime.
        Page::query()->create(['name' => 'hvtberegening_Putten', 'title' => 'Met de hand']);
        $this->postJson(self::API.'/drafts/publish', ['ids' => [...$ids, $this->example->id, (string) Str::uuid7()]])->assertOk()->assertExactJson(['done' => 1, 'refused' => [$taken->title]]);
        $this->assertTrue(Page::withDrafts()->findOrFail($taken->id)->is_draft);
        $this->get('/beregening/putten')->assertInertia(static fn (AssertableInertia $page) => $page->where('hero.title', 'Met de hand'));
    }

    public function test_a_deleted_draft_goes_to_the_archive_and_comes_back_as_a_draft(): void
    {
        $layout = PageLayout::query()->create(['page_id' => $this->example->id, 'published' => [['type' => 'usps']], 'live' => true, 'version' => 1]);
        $first = $this->draft('Putten');
        $other = $this->draft('Ermelo');
        $layout->delete();
        PageCache::store()->put('mark', 'kept', 60);
        $this->discard([$first->id, $other->id])->assertJsonPath('done', 2);
        $this->assertSame('kept', PageCache::store()->get('mark'));
        $this->assertSoftDeleted($first);

        // It is nowhere any more.
        $this->getJson(self::API.'/drafts')->assertJsonCount(0, 'rows');
        $this->getJson(self::API."/content/paginas/{$first->id}")->assertNotFound();
        $this->getJson(self::API."/builder/{$first->id}")->assertNotFound();
        $this->postJson(self::API.'/drafts/publish', ['ids' => [$first->id]])->assertJsonPath('done', 0);
        $this->getJson(self::API.'/archive?q=putten')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.id', "concept:{$first->id}")->assertJsonPath('rows.0.details', '/beregening/putten');

        // The place can be made again, and then the old one has to wait.
        $again = $this->draft('Putten');
        $this->assertNotSame($first->id, $again->id);
        $this->postJson(self::API.'/archive/restore', ['items' => ["concept:{$first->id}", "concept:{$other->id}"]])->assertOk()->assertExactJson(['done' => 1, 'refused' => [
            "{$first->title}: op het adres /beregening/putten staat nu een andere pagina of een ander concept.",
        ]]);
        $this->assertTrue($other->refresh()->is_draft);
        $this->assertSame([['type' => 'usps']], PageLayout::query()->where('page_id', $other->id)->sole()->published);
        $this->discard([$again->id])->assertJsonPath('done', 1);

        // Of two with the same address only one comes back.
        $this->postJson(self::API.'/archive/restore', ['items' => ["concept:{$first->id}", "concept:{$again->id}"]])->assertJsonPath('done', 1)->assertJsonCount(1, 'refused');
        $this->assertSame(1, Page::withDrafts()->where('name', 'hvtberegening_putten')->count());
    }

    public function test_a_page_that_is_online_can_never_be_deleted(): void
    {
        $before = $this->all();
        $this->discard(array_slice(array_keys($before), 0, 100))->assertJsonPath('done', 0);
        $this->deleteJson(self::API."/content/paginas/{$this->example->id}")->assertNotFound();
        $this->assertSame($before, $this->all());

        $draft = $this->draft('Putten');
        $this->postJson(self::API.'/drafts/publish', ['ids' => [$draft->id]]);
        $this->discard([$draft->id])->assertJsonPath('done', 0);
        $this->get('/beregening/putten')->assertOk();
        // Not even by a mistake in the code.
        $this->expectException(QueryException::class);
        $draft->refresh()->delete();
    }

    public function test_too_much_or_wrong_input_is_refused(): void
    {
        // More tries than somebody gets in a minute.
        $this->withoutMiddleware(OwnThrottle::class);
        $before = Page::withDrafts()->count();
        $lines = static fn (int $number): string => implode("\n", array_map(static fn (int $i): string => 'Plaats '.str_repeat('a', $i), range(1, $number)));
        foreach (['/places/check', '/places'] as $path) {
            foreach ([
                'places' => [['places' => ''], ['places' => "\n , \n"], ['places' => $lines(LocationCopies::MAX_PLACES + 1)], ['places' => str_repeat('x', 20001)], ['places' => ['a']]],
                'example' => [['example' => ''], ['example' => (string) Str::uuid7()], ['example' => $this->page('about')->id], ['example' => ['1']], ['example' => '1']],
                'place' => [['place' => ''], ['place' => 'Elburg'], ['place' => '<b>'], ['place' => '.*'], ['place' => ['x']]],
            ] as $field => $wrong) {
                foreach ($wrong as $input) {
                    $this->postJson(self::API.$path, [...$this->input('Putten'), ...$input])->assertUnprocessable()->assertJsonValidationErrors($field);
                }
            }
        }
        $this->postJson(self::API.'/places')->assertJsonValidationErrors(['example', 'place', 'places']);
        // An example with images in its texts, many times.
        $this->example->update(['text4' => str_repeat('a', 1_900_000)]);
        $this->send('/places', $lines(50))->assertJsonValidationErrors('places');
        foreach ([[], 'x', ['x'], [[1]], [0], array_fill(0, 101, $this->example->id)] as $ids) {
            $this->discard($ids)->assertUnprocessable();
            $this->postJson(self::API.'/drafts/publish', ['ids' => $ids])->assertUnprocessable();
        }
        $this->assertSame($before, Page::withDrafts()->count());
    }

    public function test_a_name_that_makes_a_line_too_long_is_reported(): void
    {
        $this->example->update(['title2' => str_repeat('a', 246).' Nunspeet']);
        $this->send('/places/check', "Putten\nBergen op Zoom")->assertJsonPath('rows.0.state', 'new')->assertJsonPath('rows.1.state', 'long');
        $this->send('/places', "Putten\nBergen op Zoom")->assertJsonCount(1, 'made');
    }

    public function test_the_most_places_at_once(): void
    {
        $names = array_map(static fn (int $i): string => 'Plaats '.str_repeat('a', intdiv($i, 26)).chr(97 + $i % 26), range(0, LocationCopies::MAX_PLACES - 1));
        $made = $this->send('/places', implode("\n", $names))->assertJsonCount(100, 'made')->json('made');
        $this->getJson(self::API.'/drafts')->assertOk()->assertJsonCount(100, 'rows')->assertJsonPath('total', 100);
        $this->getJson(self::API.'/drafts?page=1000000000000000000')->assertUnprocessable();
        $this->postJson(self::API.'/drafts/publish', ['ids' => $made])->assertJsonPath('done', 100);
    }

    /** What the other parts of the site know of the pages. */
    private function siteWithout(): string
    {
        return implode(',', array_map(static fn ($page): string => $page->key(), $this->app->make(ContentPages::class)->all())).$this->get('/sitemap.xml')->getContent();
    }

    /** @return array<string, array<string, mixed>> */
    private function all(): array
    {
        return Page::withDrafts()->orderBy('id')->get()->mapWithKeys(static fn (Page $page): array => [$page->id => $page->getAttributes()])->all();
    }

    private function draft(string $place): Page
    {
        $id = $this->send('/places', $place)->assertCreated()->json('made.0');

        return Page::withDrafts()->findOrFail(is_string($id) ? $id : '');
    }

    /** The address with which the Hub shows a draft. */
    private function link(Page $draft): string
    {
        $rows = (array) $this->getJson(self::API.'/drafts')->assertOk()->json('rows');
        $link = array_column($rows, 'preview', 'id')[$draft->id] ?? '';
        $this->assertIsString($link);
        $this->assertStringStartsWith('https://website.test/concept/', $link);

        return str_replace('https://website.test', '', $link);
    }

    private function page(string $name): Page
    {
        return Page::withDrafts()->where('name', $name)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function input(string $places): array
    {
        return ['example' => $this->example->id, 'place' => 'nunspeet', 'places' => $places];
    }

    /** @return TestResponse<Response> */
    private function send(string $path, string $places): TestResponse
    {
        return $this->postJson(self::API.$path, $this->input($places));
    }

    /** @return TestResponse<Response> */
    private function discard(mixed $ids): TestResponse
    {
        return $this->postJson(self::API.'/drafts/discard', ['ids' => $ids]);
    }

    /** @return TestResponse<Response> */
    private function preview(string $place): TestResponse
    {
        return $this->postJson(self::API.'/places/preview', [...$this->input(''), 'new' => $place]);
    }
}
