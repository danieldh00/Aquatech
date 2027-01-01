<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Builder\Layouts;
use App\Domains\Website\Images\ImageLibrary;
use App\Domains\Website\Images\TextPhotos;
use App\Domains\Website\Models\LighterPhoto;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Models\SiteFile;
use App\Domains\Website\Pages\PageCache;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** All photos of the website with the pages they are on, their alt text, and a lighter version of a heavy one (Melding: TAK-0635). */
final class WebsitePhotosTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website/photos';

    /** One pixel. */
    private const string WEBP = 'UklGRiQAAABXRUJQVlA4IBgAAAAwAQCdASoBAAEAAwA0JaQAA3AA/vuUAAA=';

    private const string PHOTO = 'images/1767100000_tuin.jpg';

    protected function setUp(): void
    {
        parent::setUp();
        SiteFile::query()->create(['path' => self::PHOTO, 'mime' => 'image/jpeg', 'size_bytes' => 412_000, 'content_hash' => 'x', 'data' => 'eA==']);
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_a_photo_shows_with_the_pages_it_is_on(): void
    {
        $page = $this->about('<p><img src="../../storage/'.self::PHOTO.'"> <img src="https://example.com/storage/images/ander.png"><img src="https://aquatechservice.nl/storage/images/eigen.png"></p>');
        $service = Service::query()->firstOrFail();
        $photo = $service->photos()->create(['image' => self::PHOTO]);

        $this->assertSame([
            ['kind' => 'paginas', 'id' => $page->id, 'label' => $page->shownName(), 'places' => ['Tekst 1'], 'alt' => '', 'no_alt' => true],
            ['kind' => 'diensten', 'id' => $service->id, 'label' => $service->title, 'places' => ['Afbeeldingen, foto 1'], 'alt' => null, 'no_alt' => false],
        ], $this->photo(self::PHOTO)['pages'] ?? null);
        $this->assertNull($this->photo('images/ander.png'));
        $this->assertNull($this->photo('images/eigen.png')['size'] ?? null);

        $page->update(['text1' => 'Leeg']);
        $photo->delete();
        $this->assertSame([], $this->photo(self::PHOTO)['pages'] ?? null);
    }

    public function test_an_alt_text_shows_on_the_site(): void
    {
        $page = $this->about('<p>Tekst <img src="/storage/'.self::PHOTO.'" alt=""></p>');
        $this->alt('paginas', $page->id, " Een \"pomp\"\n<b> ")->assertOk()->assertExactJson(['alt' => 'Een "pomp" <b>']);
        $this->assertSame('<p>Tekst <img src="/storage/'.self::PHOTO.'" alt="Een &quot;pomp&quot; <b>"></p>', $page->refresh()->text1);
        $this->assertSame('Een "pomp" <b>', data_get($this->photo(self::PHOTO), 'pages.0.alt'));
        $this->assertSame([['path' => self::PHOTO, 'alt' => 'Een "pomp" <b>']], TextPhotos::in($page->text1 ?? ''));
        $this->get('/over-ons')->assertOk()->assertSee('Een &quot;pomp&quot;', false);

        // The same again changes nothing, so the kept pages stay.
        $version = PageCache::version();
        $this->alt('paginas', $page->id, 'Een "pomp" <b>')->assertOk();
        $this->assertSame($version, PageCache::version());
    }

    public function test_an_alt_text_in_the_page_builder_and_with_a_project(): void
    {
        $page = Page::query()->where('name', 'contact')->firstOrFail();
        $blocks = [['type' => 'text', 'html' => '<p><img src="/storage/'.self::PHOTO.'"></p>']];
        $layout = PageLayout::query()->create(['page_id' => $page->id, 'version' => 1, 'live' => true, 'published' => $blocks, 'draft' => $blocks]);
        $project = Project::query()->create(['title' => 'Tuin', 'slug' => 'tuin']);
        $photo = $project->photos()->create(['image' => self::PHOTO, 'text' => '<img src="/storage/'.self::PHOTO.'">']);

        $this->alt('paginas', $page->id, 'Een pomp')->assertOk();
        $this->alt('projecten', $project->id, 'Een tuin')->assertOk();

        $new = '<p><img src="/storage/'.self::PHOTO.'" alt="Een pomp"></p>';
        $layout->refresh();
        $this->assertSame([$new, $new, null], [data_get($layout->published, '0.html'), data_get($layout->draft, '0.html'), $layout->previous]);
        $this->assertSame('<img src="/storage/'.self::PHOTO.'" alt="Een tuin">', $photo->refresh()->text);
        // An open editor may not put the old text back without asking; nothing changed means no new version.
        $version = $layout->version;
        $this->assertGreaterThan(1, $version);
        Layouts::describePhoto($page, self::PHOTO, 'Een pomp');
        $this->assertSame($version, $layout->refresh()->version);
    }

    public function test_every_place_gets_the_lighter_photo_and_the_original_can_come_back(): void
    {
        $html = '<p>Tekst <img src="/storage/'.self::PHOTO.'" alt="Een tuin"></p>';
        $page = $this->about($html);
        $page->update(['image1' => self::PHOTO]);
        $other = $page->image2;
        $draft = Page::query()->create(['name' => 'hvtberegening_ergens', 'title' => 'Ergens', 'image1' => self::PHOTO, 'is_draft' => true]);
        $service = Service::query()->create(['title' => 'Pomp', 'slug' => 'pomp', 'image' => self::PHOTO]);
        $added = $service->photos()->create(['image' => self::PHOTO]);
        $project = Project::query()->create(['title' => 'Tuin', 'slug' => 'tuin', 'image' => self::PHOTO]);
        $photo = $project->photos()->create(['image' => self::PHOTO, 'text' => $html]);
        $blocks = [['type' => 'gallery', 'items' => [['image' => self::PHOTO, 'alt' => 'Een tuin']]], ['type' => 'text', 'html' => $html]];
        $layout = PageLayout::query()->create(['page_id' => Page::query()->where('name', 'contact')->value('id'), 'version' => 1, 'live' => true, 'published' => $blocks, 'draft' => $blocks]);
        $this->assertTrue($this->photo(self::PHOTO)['heavy'] ?? null);

        $new = $this->lighten(self::PHOTO)->assertOk()->json('path');
        $this->assertIsString($new);
        $this->assertMatchesRegularExpression('~^images/\d+_tuin-\w{4}\.webp$~', $new);
        $inText = '<p>Tekst <img src="/storage/'.$new.'" alt="Een tuin"></p>';
        $places = static fn (): array => [
            $page->refresh()->image1, $page->text1, Page::withDrafts()->findOrFail($draft->id)->image1, $service->refresh()->image, $added->refresh()->image,
            $project->refresh()->image, $photo->refresh()->image, $photo->text,
            data_get($layout->refresh()->published, '0.items.0.image'), data_get($layout->published, '1.html'), data_get($layout->draft, '0.items.0.image'),
        ];
        $this->assertSame([$new, $inText, $new, $new, $new, $new, $new, $inText, $new, $inText, $new], $places());
        $this->assertSame($other, $page->image2);
        // An open editor may not put the old photo back without asking.
        $this->assertGreaterThan(1, $layout->version);
        $this->get('/over-ons')->assertOk()->assertSee($new, false)->assertDontSee('1767100000_tuin', false);
        $this->assertSame([412_000, false], [$this->photo($new)['original_size'] ?? null, $this->photo($new)['heavy'] ?? null]);
        $this->assertNull($this->photo(self::PHOTO));
        $this->assertNotContains(self::PHOTO, app(ImageLibrary::class)->paths());
        // Other sites can link to it.
        $this->get('/storage/'.self::PHOTO)->assertOk();

        $this->postJson(self::API.'/original', ['path' => $new])->assertOk()->assertExactJson(['path' => self::PHOTO]);
        $this->assertSame([self::PHOTO, self::PHOTO, self::PHOTO], [$places()[0], $places()[2], $places()[8]]);
        $this->assertNull($this->photo($new));

        // Once more takes the same file.
        $this->assertSame($new, $this->lighten(self::PHOTO)->assertOk()->json('path'));
        $this->assertSame($new, $places()[0]);
        $this->assertSame(2, SiteFile::query()->count());
    }

    public function test_a_photo_of_the_old_site_can_be_lighter_too(): void
    {
        $old = 'images/1720618509_onderhoud-aan-een-beregeningsysteem.webp';
        $this->assertTrue($this->photo($old)['heavy'] ?? null);
        $new = $this->lighten($old)->assertOk()->json('path');
        $this->assertIsString($new);
        $this->assertNull($this->photo($old));
        $this->assertSame(550_186, $this->photo($new)['original_size'] ?? null);
    }

    public function test_wrong_input_changes_nothing(): void
    {
        $page = $this->about('<img src="/storage/'.self::PHOTO.'">');
        $this->alt('reviews', $page->id, 'a')->assertJsonValidationErrors('kind');
        $this->alt('paginas', 'x', 'a')->assertJsonValidationErrors('id');
        $this->alt('paginas', $page->id, 'a', '../../.env')->assertJsonValidationErrors('path');
        $this->alt('paginas', $page->id, str_repeat('a', 301))->assertJsonValidationErrors('alt');
        $this->alt('paginas', (string) Str::uuid7(), 'a')->assertNotFound();
        $this->alt('paginas', $page->id, 'a', 'images/niet-hier.png')->assertOk();
        $this->assertSame('<img src="/storage/'.self::PHOTO.'">', $page->refresh()->text1);

        $this->lighten('images/niet-hier.jpg')->assertNotFound();
        $this->lighten('../../.env')->assertUnprocessable();
        $this->lighten(self::PHOTO, 'geen foto')->assertUnprocessable();
        // Damaged, and no WebP.
        $this->lighten(self::PHOTO, substr((string) base64_decode(self::WEBP, true), 0, 30))->assertUnprocessable();
        $this->lighten(self::PHOTO, (string) base64_decode('R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==', true))->assertUnprocessable();
        // Not lighter than it was.
        SiteFile::query()->create(['path' => 'images/1_klein.jpg', 'mime' => 'image/jpeg', 'size_bytes' => 1, 'content_hash' => 'y', 'data' => 'eA==']);
        $this->lighten('images/1_klein.jpg')->assertUnprocessable();
        $this->postJson(self::API.'/original', ['path' => self::PHOTO])->assertNotFound();
        $this->assertSame([0, 2], [LighterPhoto::query()->count(), SiteFile::query()->count()]);

        // A lighter one is not made lighter again.
        $new = $this->lighten(self::PHOTO)->assertOk()->json('path');
        $this->assertIsString($new);
        $this->lighten($new)->assertUnprocessable();
    }

    private function about(string $text): Page
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $page->update(['text1' => $text]);

        return $page;
    }

    /** @return TestResponse<Response> */
    private function alt(string $kind, string $id, string $alt, string $path = self::PHOTO): TestResponse
    {
        return $this->putJson(self::API.'/alt', ['kind' => $kind, 'id' => $id, 'path' => $path, 'alt' => $alt]);
    }

    /** @return TestResponse<Response> */
    private function lighten(string $path, ?string $photo = null): TestResponse
    {
        // A fake file has the kind of its name, a real one that of its content.
        $file = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($file, $photo ?? (string) base64_decode(self::WEBP, true));

        return $this->post(self::API.'/lighter', ['path' => $path, 'photo' => new UploadedFile($file, 'foto.webp', test: true)], ['Accept' => 'application/json']);
    }

    /** @return array<mixed>|null Null when the photo is not in the list */
    private function photo(string $path): ?array
    {
        $photos = $this->getJson(self::API)->assertOk()->json('photos');
        $found = collect(is_array($photos) ? $photos : [])->firstWhere('path', $path);

        return is_array($found) ? $found : null;
    }
}
