<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Images\ImageLibrary;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\PageLayout;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\Review;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Models\SiteFile;
use App\Domains\Website\Pages\DatabasePages;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** What was deleted from the website can come back, or go for good (Melding: TAK-0635). */
final class WebsiteArchiveTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_a_service_leaves_the_site_and_comes_back_at_the_same_address(): void
    {
        $service = Service::query()->firstOrFail();
        $service->photos()->create(['image' => 'images/1_a.png']);
        $path = "/diensten/{$service->slug}";
        $sitemap = $this->get('/sitemap.xml')->assertSee($path)->getContent();
        $page = app(DatabasePages::class)->find(ltrim($path, '/'));

        $this->deleteJson(self::API."/content/diensten/{$service->id}")->assertNoContent();
        $this->get($path)->assertNotFound();
        $this->get('/sitemap.xml')->assertDontSee($path);
        // Its photos are away with it, but not in the archive by themselves.
        $this->getJson(self::API.'/archive')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.id', "dienst:{$service->id}")->assertJsonPath('rows.0.name', $service->title)->assertJsonPath('rows.0.details', $path);

        $this->restore("dienst:{$service->id}")->assertOk()->assertExactJson(['done' => 1, 'refused' => []]);
        $this->assertSame($sitemap, $this->get('/sitemap.xml')->getContent());
        $this->get($path)->assertOk();
        $this->assertEquals($page, app(DatabasePages::class)->find(ltrim($path, '/')));
        $this->getJson(self::API.'/archive')->assertJsonCount(0, 'rows');
    }

    public function test_an_address_that_is_used_again_blocks_putting_back(): void
    {
        $old = Service::query()->create(['title' => 'Oud', 'slug' => 'zelfde-adres']);
        $old->delete();
        Service::query()->create(['title' => 'Nieuw', 'slug' => 'Zelfde-Adres']);
        $draft = Page::query()->create(['name' => 'hvtberegening_ergens', 'title' => 'Ergens', 'is_draft' => true]);
        $draft->delete();
        Page::query()->create(['name' => 'beregening_Ergens', 'title' => 'Ander']);
        $review = Review::query()->create(['name' => 'Voorbeeld', 'text' => 'Prima']);
        $review->delete();

        $this->restore("dienst:{$old->id}", "concept:{$draft->id}", "review:{$review->id}")->assertOk()->assertExactJson(['done' => 1, 'refused' => [
            'Oud: het adres /diensten/zelfde-adres is nu van een andere dienst.',
            'Ergens: op het adres /beregening/ergens staat nu een andere pagina of een ander concept.',
        ]]);
        $this->assertSoftDeleted($old);
        $this->assertNotSoftDeleted($review);
    }

    public function test_a_photo_only_comes_back_when_its_service_is_there(): void
    {
        $service = Service::query()->create(['title' => 'Dienst', 'slug' => 'dienst']);
        $photo = $service->photos()->create(['image' => 'images/1_a.png']);
        $photo->delete();
        $service->delete();
        $this->getJson(self::API.'/archive?kind=afbeelding')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.name', 'Foto bij Dienst')->assertJsonPath('rows.0.image', 'images/1_a.png');

        $this->restore("afbeelding:{$photo->id}")->assertExactJson(['done' => 0, 'refused' => ['Foto bij Dienst: zet eerst Dienst terug.']]);
        // Both at once works, whichever comes first.
        $this->restore("afbeelding:{$photo->id}", "dienst:{$service->id}")->assertExactJson(['done' => 2, 'refused' => []]);
        $this->assertNotSoftDeleted($photo);
    }

    public function test_the_images_go_only_when_it_is_deleted_for_good_and_nothing_else_shows_them(): void
    {
        foreach (['banner', 'foto', 'oude-foto', 'gedeeld', 'origineel', 'blok', '17_foto 1 (klein)', '18_foto 2 (klein)'] as $name) {
            SiteFile::query()->create(['path' => "images/{$name}.png", 'mime' => 'image/png', 'size_bytes' => 1, 'content_hash' => $name, 'data' => 'eA==']);
        }
        $project = Project::query()->create(['title' => 'Project', 'slug' => 'weg', 'image' => 'images/banner.png']);
        foreach (['foto', 'gedeeld', 'origineel', '17_foto 1 (klein)', '18_foto 2 (klein)'] as $name) {
            $project->photos()->create(['image' => "images/{$name}.png"]);
        }
        $project->photos()->create(['image' => 'images/oude-foto.png'])->delete();
        Service::query()->create(['title' => 'Ander', 'slug' => 'ander', 'text1' => '<img src="/storage/images/gedeeld.png"><img src="/storage/images/17_foto%201%20%28klein%29.png">']);
        DB::table('site_lighter_photos')->insert(['id' => fake()->uuid(), 'tenant_id' => $project->getAttribute('tenant_id'), 'heavy' => 'images/origineel.png', 'lighter' => 'images/licht.webp']);
        $draft = Page::query()->create(['name' => 'hvtberegening_ergens', 'title' => 'Ergens', 'is_draft' => true]);
        PageLayout::query()->create(['page_id' => $draft->id, 'version' => 1, 'live' => false, 'draft' => [['type' => 'gallery', 'items' => [['image' => 'images/blok.png']]]]]);
        $keys = ["project:{$project->id}", "concept:{$draft->id}"];

        // What is not in the archive cannot be deleted here.
        $this->deleteForGood($keys)->assertOk()->assertJsonPath('done', 0);
        $project->delete();
        $draft->delete();
        $this->assertSame(8, SiteFile::query()->count());
        // Fortify takes a code once; the test does not wait for the next one.
        Cache::forget('fortify.2fa_timestep.'.hash_hmac('sha256', 'JBSWY3DPEHPK3PXP', config()->string('app.key')));
        $this->deleteForGood($keys)->assertOk()->assertJsonPath('done', 2);
        $this->assertModelMissing($project);
        $this->assertDatabaseMissing('site_project_photos', ['project_id' => $project->id]);
        $this->assertDatabaseMissing('site_page_layouts', ['page_id' => $draft->id]);
        $this->assertSame(['images/17_foto 1 (klein).png', 'images/gedeeld.png', 'images/origineel.png'], SiteFile::query()->orderBy('path')->pluck('path')->all());
        $this->assertSame(['website.archive_deleted'], DB::table('audit_log')->where('event', 'like', 'website.%')->pluck('event')->all());
        // Of the old site nothing goes: those files are not in the database.
        $this->assertNotSame([], app(ImageLibrary::class)->paths());
    }

    public function test_deleting_for_good_asks_who_you_are_and_the_full_right(): void
    {
        $review = Review::query()->create(['name' => 'Voorbeeld', 'text' => 'Prima']);
        $review->delete();
        $keys = ["review:{$review->id}"];
        $this->deleteForGood($keys, password: 'fout')->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->deleteForGood($keys, code: '000000')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->deleteForGood($keys, code: '')->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertSoftDeleted($review);
        $this->deleteForGood($keys)->assertOk();
        $this->assertModelMissing($review);
        $this->deleteForGood($keys)->assertUnprocessable(); // the same code twice
        $this->deleteForGood($keys)->assertTooManyRequests();
    }

    public function test_each_step_needs_its_own_right(): void
    {
        $calls = fn (): array => array_map(static fn (TestResponse $answer): int => $answer->getStatusCode(), [
            ...array_map(fn (string $path): TestResponse => $this->getJson(self::API."/{$path}"), ['photos', 'places', 'drafts', 'archive']),
            $this->putJson(self::API.'/photos/alt', []),
            ...array_map(fn (string $path): TestResponse => $this->postJson(self::API."/{$path}", []), [
                'photos/lighter', 'photos/original', 'places/check', 'places/preview', 'places', 'drafts/discard', 'archive/restore', 'drafts/publish', 'archive/delete',
            ]),
        ]);
        $read = [200, 200, 200, 200];
        foreach ([
            [[], array_fill(0, 14, 403)],
            [['website.inzien'], [...$read, ...array_fill(0, 10, 403)]],
            [['website.bewerken'], [...$read, ...array_fill(0, 8, 422), 403, 403]],
            [['website.bewerken', 'website.publiceren'], [...$read, ...array_fill(0, 8, 422), 422, 403]],
            [['website.volledig'], [...$read, ...array_fill(0, 8, 422), 403, 422]],
        ] as [$rights, $expected]) {
            $this->actingAs(User::factory()->withRole('installateur')->create(['right_changes' => ['added' => $rights, 'removed' => []]]));
            $this->assertSame($expected, $calls(), implode(',', $rights));
        }
        $this->app->make('auth')->forgetGuards();
        $this->assertSame(array_fill(0, 14, 401), $calls());
    }

    /** A page with many photos asks for what they belong to once. */
    public function test_the_list_of_photos_does_not_ask_per_photo(): void
    {
        $service = Service::query()->firstOrFail();
        $count = function (int $photos) use ($service): int {
            foreach (range(1, $photos) as $number) {
                $service->photos()->create(['image' => "images/{$number}_a.png"])->delete();
            }
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson(self::API.'/archive?kind=afbeelding')->assertOk();

            return count(DB::getQueryLog());
        };
        $count(1); // the first request also reads what is kept afterwards
        $this->assertSame($count(1), $count(10));
    }

    public function test_searching_and_pages(): void
    {
        foreach (range(1, 51) as $number) {
            Review::query()->create(['name' => "Naam {$number}", 'text' => 'Prima'])->delete();
        }
        Service::query()->firstOrFail()->photos()->create(['image' => 'images/1_a.png'])->delete();
        $list = fn (string $query): TestResponse => $this->getJson(self::API."/archive{$query}")->assertOk();
        $list('')->assertJsonCount(50, 'rows')->assertJsonPath('total', 52)->assertJsonPath('per_page', 50);
        $list('?page=2')->assertJsonCount(2, 'rows');
        $list('?q=naam+51')->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.kind', 'Review');
        $list('?q=%25')->assertJsonCount(0, 'rows');
        $list('?q=naam&kind=afbeelding')->assertJsonCount(0, 'rows')->assertJsonPath('total', 0);
        $this->getJson(self::API.'/archive?kind=pagina')->assertUnprocessable();
        $this->postJson(self::API.'/archive/restore', [])->assertUnprocessable();
        $this->restore('pagina:1', "review:1'", 'x')->assertOk()->assertExactJson(['done' => 0, 'refused' => []]);
    }

    /** @return TestResponse<Response> */
    private function restore(string ...$keys): TestResponse
    {
        return $this->postJson(self::API.'/archive/restore', ['items' => $keys]);
    }

    /**
     * @param  list<string>  $keys
     * @return TestResponse<Response>
     */
    private function deleteForGood(array $keys, string $password = 'password', ?string $code = null): TestResponse
    {
        return $this->postJson(self::API.'/archive/delete', ['items' => $keys, 'password' => $password, 'code' => $code ?? app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')]);
    }
}
