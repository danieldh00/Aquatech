<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Models\SiteFile;
use App\Domains\Website\Seo\Check;
use App\Domains\Website\Seo\Links;
use App\Domains\Website\Seo\SeoTips;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** What the SEO tips of the website find, where links go, and the choices for the sitemap (Melding: TAK-0635). */
final class WebsiteSeoTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website/seo';

    #[TestWith(['../../contact', 'ok', '/contact'])]
    #[TestWith(['https://www.aquatechservice.nl/over-ons?x=1#team', 'ok', '/over-ons'])]
    #[TestWith(['../../quotation', 'redirect', '/offerte-aanvragen'])]
    #[TestWith(['/diensten/water-&-pomptechniek', 'ok', '/diensten/water-&-pomptechniek'])]
    #[TestWith(['/diensten/bestaat-niet', 'broken', '/diensten/bestaat-niet'])]
    #[TestWith(['/hvtberegening/bestaat-niet', 'broken', '/hvtberegening/bestaat-niet'])]
    #[TestWith(['/beregening/bestaat-niet', 'broken', '/beregening/bestaat-niet'])]
    #[TestWith(['/beregening/elburg', 'ok', '/beregening/elburg'])]
    #[TestWith(["/hvtberegening/'t%20harde", 'ok', "/hvtberegening/'t harde"])]
    #[TestWith(['/bestaat-niet', 'broken', '/bestaat-niet'])]
    #[TestWith(['/pdf/privacyverklaring-aquatech-service.pdf', 'ok', '/pdf/privacyverklaring-aquatech-service.pdf'])]
    #[TestWith(['/storage/images/../../.env', 'broken', '/.env'])]
    #[TestWith(['/diensten/caf%E9', 'broken', '/diensten/caf%E9'])]
    #[TestWith(['/diensten/%00', 'broken', "/diensten/\0"])]
    public function test_where_a_link_goes(string $href, string $state, string $to): void
    {
        $target = app(Links::class)->target($href, '/hvtberegening/elburg');
        $this->assertNotNull($target);
        $this->assertSame([$state, $to], [$target['state'], $target['to']]);
    }

    public function test_a_page_with_a_link_that_is_no_text_still_opens(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = Page::query()->where('name', 'hvtberegening_zwolle')->firstOrFail();
        $page->forceFill(['text1' => '<p><a href="/diensten/caf%E9">Cafe</a><img src="/storage/images/caf%E9.jpg"></p>'])->save();
        $this->getJson("http://localhost/api/website/content/paginas/{$page->id}")->assertOk();
        $this->getJson(self::API)->assertOk()->assertSee('caf%E9');
    }

    public function test_two_projects_with_the_same_name_are_named_as_duplicates(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $projects = Project::query()->limit(2)->get();
        $this->assertCount(2, $projects);
        foreach ($projects as $project) {
            $project->forceFill(['title' => 'Hetzelfde project', 'meta_description' => 'Dezelfde omschrijving van een project.'])->save();
        }
        $groups = $this->getJson(self::API)->assertOk()->json('groups');
        self::assertIsArray($groups);
        $found = array_column($groups, null, 'check');
        foreach (['duplicate-title', 'duplicate-description'] as $check) {
            foreach ($projects as $project) {
                $this->assertContains($project->id, (array) data_get($found, "{$check}.pages.*.id"), $check);
            }
        }
    }

    #[TestWith(['mailto:info@example.com'])]
    #[TestWith(['tel:0612345678'])]
    #[TestWith(['https://example.com/x'])]
    #[TestWith(['#boven'])]
    #[TestWith([''])]
    public function test_a_link_to_elsewhere_is_not_checked(string $href): void
    {
        $this->assertNull(app(Links::class)->target($href, '/'));
    }

    #[TestWith(['/diensten/aanleg-onderhoud-&amp;amp;-service', ' Bedoeld is waarschijnlijk /diensten/aanleg-onderhoud-&-service.'])]
    #[TestWith(['/over-on', ' Bedoeld is waarschijnlijk /over-ons.'])]
    #[TestWith(['/x', ''])]
    public function test_a_broken_link_names_the_page_it_was_meant_for(string $href, string $meant): void
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['text1' => "<p><a href=\"{$href}\">onderhoud</a></p>"]);

        $tip = array_find(app(SeoTips::class)->for("paginas:{$page->id}") ?? [], static fn (array $tip): bool => $tip['check'] === 'broken-link');
        $this->assertNotNull($tip);
        $this->assertStringEndsWith("en dat bestaat niet.{$meant}", $tip['detail']);
    }

    public function test_no_text_of_the_site_has_a_broken_link(): void
    {
        $this->assertNotContains('broken-link', array_column(array_merge(...array_column(app(SeoTips::class)->all(), 'tips')), 'check'));
    }

    public function test_tips_follow_the_content(): void
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['meta_title' => 'Over ons', 'meta_description' => str_repeat('Over ons bedrijf. ', 5), 'image3' => null, 'text1' => 'Een eigen tekst over ons bedrijf.']);
        $this->assertSame([], $this->checks($page));

        $page->update([
            'meta_title' => str_repeat('lang ', 13), 'meta_description' => null, 'image1' => 'images/weg.jpg',
            'text1' => '<p><a href="/weg">Lees meer</a> <a href="/quotation">offerte</a><img src="data:image/png;base64,'.str_repeat('A', 30000).'"></p>',
        ]);
        $this->assertSame([
            'broken-link', 'missing-image', 'missing-description', 'missing-alt', 'vague-link', 'inline-image', 'redirected-link', 'long-title',
        ], $this->checks($page));

        $page->update(['meta_title' => 'contact', 'meta_description' => 'Kort', 'title' => '', 'text1' => '', 'image1' => null]);
        Page::query()->where('name', 'contact')->firstOrFail()->update(['meta_title' => 'Contact']);
        $this->assertSame(['duplicate-title', 'missing-heading', 'short-description'], $this->checks($page));

        $page->update(['meta_title' => ' ', ...array_fill_keys(['title2', 'title3', 'text1', 'text2', 'text3'], '')]);
        $this->assertSame(['missing-title', 'empty-page', 'missing-heading', 'short-description'], $this->checks($page));
    }

    public function test_pages_that_only_differ_in_the_name_of_a_place(): void
    {
        $page = Page::query()->where('name', 'hvtberegening_soest')->firstOrFail();
        $this->assertSame(['same-text', 'duplicate-description', 'fixed-title'], $this->checks($page));

        $page->update([
            'title2' => 'Een eigen zin over de zandgrond hier.', 'meta_title' => 'Tuin sproeien op zandgrond',
            'meta_description' => 'In deze plaats legden wij vorig jaar drie bronnen aan in droge zandgrond.',
            ...array_fill_keys(['text1', 'text2', 'text3', 'text4'], '<p>Het grondwater staat hier dieper dan in de polder.</p>'),
        ]);
        $this->assertSame([], $this->checks($page));
    }

    public function test_an_address_that_shows_another_page_and_a_page_without_links(): void
    {
        $this->assertSame(['other-page'], $this->checks($this->hiddenPage()));

        $alone = Page::query()->where('name', 'hvtberegening-maarsbergen')->firstOrFail();
        $this->assertSame(['no-links'], $this->checks($alone));
        Page::query()->where('name', 'about')->firstOrFail()->update(['text1' => '<a href="/hvtberegening/maarsbergen">beregening in Maarsbergen</a>']);
        $this->assertSame([], $this->checks($alone));
    }

    public function test_a_page_without_links_goes_on_the_sitemap_or_is_ignored(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $page = Page::query()->where('name', 'hvtberegening-maarsbergen')->firstOrFail();

        $this->get('/sitemap.xml')->assertDontSee('maarsbergen');
        $this->choose($page, 'show')->assertNoContent();
        $this->assertNotContains('no-links', $this->checks($page));
        $this->get('/sitemap.xml')->assertSee('/beregening/maarsbergen<', false);
        $this->get('/beregening/maarsbergen')->assertOk()->assertSee('Beregening Maarsbergen');
        $this->getJson(self::API)->assertOk()->assertJsonPath('chosen', [['id' => $page->id, 'label' => $page->shownName(), 'shown' => true]]);
        $this->assertDatabaseHas('audit_log', ['event' => 'website.sitemap_choice']);

        $this->choose($page, 'ignore')->assertNoContent();
        $this->assertSame([], $this->checks($page));
        $this->get('/sitemap.xml')->assertDontSee('maarsbergen');
        $this->choose($page, 'undo')->assertNoContent();
        $this->assertSame(['no-links'], $this->checks($page));

        // The address of this one shows the location page with that name.
        $double = Page::query()->where('name', 'waterbron-laten-maken-nunspeet')->firstOrFail();
        $this->choose($double, 'show')->assertJsonValidationErrors('choice');
        $this->choose($double, 'ignore')->assertNoContent();
        $this->assertSame([], $this->checks($double));

        $this->choose(Page::query()->where('name', 'contact')->firstOrFail(), 'ignore')->assertJsonValidationErrors('choice');
        $this->choose($page, 'weg')->assertJsonValidationErrors('choice');
        $this->postJson(self::API.'/sitemap/0193a1c2-7d4e-7f00-8a00-0000000f0201', ['choice' => 'show'])->assertNotFound();
    }

    public function test_a_heavy_upload(): void
    {
        $service = Service::query()->firstOrFail();
        $service->photos()->delete();
        $service->update(['image' => $this->upload('zwaar.jpg', 400_000), 'image2' => null]);
        $this->assertContains('large-image', $this->checks($service));
        $service->update(['image' => $this->upload('licht.jpg', 100_000)]);
        $this->assertNotContains('large-image', $this->checks($service));
    }

    public function test_the_list_and_the_form_show_the_tips(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->hiddenPage();
        $this->getJson(self::API)->assertOk()->assertJsonPath('groups.0.check', 'other-page')->assertJsonPath('groups.0.pages.0.kind', 'paginas')
            ->assertJsonStructure(['groups' => [['pages' => [['tips' => [['place', 'detail']]]]]], 'total', 'without_tips', 'sitemap']);

        $about = Page::query()->where('name', 'about')->firstOrFail();
        $about->update(['meta_description' => null]);
        $form = "http://localhost/api/website/content/paginas/{$about->id}";
        $shown = $this->getJson($form)->assertOk()->assertJsonPath('seo.tips.0.check', 'missing-description')->assertJsonPath('seo.tips.0.place', 'Meta omschrijving');
        // After a save they are about what was saved.
        $this->putJson($form, [...(array) $shown->json('values'), 'meta_description' => str_repeat('Over ons bedrijf. ', 5)])->assertOk()
            ->assertJsonMissing(['check' => 'missing-description']);
        // Content without a page of its own.
        $this->getJson('http://localhost/api/website/content/stappen/new')->assertJsonPath('seo', null);
    }

    public function test_no_tip_is_about_changing_an_address(): void
    {
        foreach (Check::cases() as $check) {
            $this->assertDoesNotMatchRegularExpression('~(wijzig|verander|hernoem|pas)\w* (de|het) (url|adres|paginanaam|naam)~i', $check->advice());
            $this->assertStringStartsWith('https://developers.google.com/', $check->source() ?? 'https://developers.google.com/');
        }
    }

    /** Capitals do not matter in an address, so the older page with this name is shown. */
    private function hiddenPage(): Page
    {
        return Page::query()->create(['name' => 'hvtberegening_DOORN', 'title' => 'Beregening']);
    }

    /** @return list<string> */
    private function checks(Page|Service $item): array
    {
        $tips = app(SeoTips::class)->for(($item instanceof Page ? 'paginas' : 'diensten').":{$item->id}");
        $this->assertNotNull($tips);

        return array_values(array_unique(array_map(static fn (array $tip): string => $tip['check'], $tips)));
    }

    private function upload(string $name, int $size): string
    {
        SiteFile::query()->create(['path' => "images/{$name}", 'mime' => 'image/jpeg', 'size_bytes' => $size, 'content_hash' => 'x', 'data' => 'eA==']);

        return "images/{$name}";
    }

    /** @return TestResponse<Response> */
    private function choose(Page $page, string $choice): TestResponse
    {
        return $this->postJson(self::API."/sitemap/{$page->id}", ['choice' => $choice]);
    }
}
