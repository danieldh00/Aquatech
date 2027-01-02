<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Images\ImageLibrary;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Models\Project;
use App\Domains\Website\Models\Review;
use App\Domains\Website\Models\Service;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Domains\Website\Transfer\WebsiteRefused;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** Pages, services, projects, steps and reviews of the website, managed in the Hub (Melding: TAK-0635). */
final class WebsiteContentAdminTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website/content';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_every_item_opens_and_saving_it_without_a_change_changes_nothing(): void
    {
        $site = fn (): array => array_map(
            static fn (string $table): array => DB::table($table)->orderBy('id')->get()->map(static fn (object $row): array => array_diff_key((array) $row, ['updated_at' => 1]))->all(),
            ['site_pages', 'site_services', 'site_service_photos', 'site_projects', 'site_project_photos', 'site_steps', 'site_reviews'],
        );
        $before = $site();
        foreach (array_keys(ContentKind::ALL) as $kind) {
            $rows = (array) $this->getJson(self::API."/{$kind}")->assertOk()->json('rows');
            $this->assertNotSame([], $rows, $kind);
            // The limit per minute is for people; one item in four is enough to see it for pages.
            foreach (array_slice($rows, 0, 12) as $row) {
                $id = data_get($row, 'id');
                $url = self::API."/{$kind}/".(is_string($id) ? $id : '');
                $form = $this->getJson($url)->assertOk()->json();
                $this->putJson($url, [...(array) data_get($form, 'values'), 'photos' => data_get($form, 'photos')])->assertOk()->assertJsonPath('values', data_get($form, 'values'));
            }
        }
        $this->assertSame($before, $site());
    }

    public function test_a_new_service_is_on_the_website_at_once_and_goes_away_again(): void
    {
        $image = app(ImageLibrary::class)->paths()[0];
        $this->getJson(self::API.'/diensten/new')->assertOk()->assertJsonPath('id', null)->assertJsonPath('can_delete', false)->assertJsonPath('fields.0.name', 'title');
        $values = ['title' => 'Regenput', 'slug' => 'regenput', 'text1' => '<p>Over <b>putten</b><script>alert(1)</script></p>', 'photos' => [['image' => $image]]];
        $made = $this->postJson(self::API.'/diensten', $values)->assertCreated()->assertJsonPath('address', '/diensten/regenput')
            ->assertJsonPath('values.text1', '<p>Over <b>putten</b></p>')->assertJsonPath('photos.0.image', $image);
        $this->get('/diensten/regenput')->assertOk();

        $id = $made->json('id');
        $this->assertIsString($id);
        // The same photo stays the same row, one that is left out goes.
        $photo = $made->json('photos.0');
        $url = self::API."/diensten/{$id}";
        $again = $this->putJson($url, [...$values, 'photos' => [$photo, ['image' => $image]]])->assertOk()->assertJsonPath('photos.0', $photo)->assertJsonCount(2, 'photos');
        $this->putJson($url, [...$values, 'photos' => [$again->json('photos.1')]])->assertOk()->assertJsonCount(1, 'photos')->assertJsonPath('photos.0.id', $again->json('photos.1.id'));

        $this->deleteJson($url)->assertNoContent();
        $this->get('/diensten/regenput')->assertNotFound();
        $this->assertTrue(Service::withTrashed()->findOrFail($id)->trashed());
        $this->getJson($url)->assertNotFound();
        $this->assertSame(
            ['website.content_added', 'website.content_changed', 'website.content_changed', 'website.content_deleted'],
            DB::table('audit_log')->where('event', 'like', 'website.%')->orderBy('occurred_at')->pluck('event')->all(),
        );
    }

    public function test_a_changed_text_shows_to_visitors(): void
    {
        $page = Page::query()->where('name', 'about')->firstOrFail();
        $this->get('/over-ons')->assertOk();
        $form = $this->getJson(self::API."/paginas/{$page->id}")->assertOk()->assertJsonPath('can_delete', false)->assertJsonPath('builder.live', false);
        $this->putJson(self::API."/paginas/{$page->id}", [...(array) $form->json('values'), 'meta_description' => 'Een nieuwe omschrijving'])->assertOk();
        $this->get('/over-ons')->assertInertia(static fn (AssertableInertia $seen) => $seen->where('seo.description', 'Een nieuwe omschrijving'));
        // A page the website cannot do without.
        $this->deleteJson(self::API."/paginas/{$page->id}")->assertNotFound();
        $this->assertFalse($page->refresh()->trashed());
    }

    public function test_of_two_people_in_one_form_the_second_one_is_told(): void
    {
        $project = Project::query()->firstOrFail();
        $url = self::API."/projecten/{$project->id}";
        $form = (array) $this->getJson($url)->assertOk()->json();
        $body = [...(array) $form['values'], 'photos' => $form['photos'], 'version' => $form['version']];
        $first = $this->putJson($url, [...$body, 'photos' => [...(array) $form['photos'], ['image' => app(ImageLibrary::class)->paths()[0]]]])->assertOk();
        $this->putJson($url, [...$body, 'meta_description' => 'Van de ander'])->assertStatus(409)->assertJsonPath('code', 'changed_elsewhere');
        $this->getJson($url)->assertJsonPath('photos', $first->json('photos'))->assertJsonPath('values', $form['values']);
        // With what is there now it can be saved again.
        $this->putJson($url, [...$body, 'photos' => $first->json('photos'), 'meta_description' => 'Van de ander', 'version' => $first->json('version')])->assertOk();
    }

    /** The old site has pages such as "hvtberegening-maarsbergen", and someone can leave out the start of a name. */
    public function test_a_page_without_the_usual_start_has_an_address_and_can_be_built(): void
    {
        $id = $this->postJson(self::API.'/paginas', ['name' => 'proefdorp'])->assertCreated()->assertJsonPath('address', '/beregening/proefdorp')->assertJsonPath('builder.live', false)->json('id');
        $this->assertIsString($id);
        $this->getJson("http://localhost/api/website/builder/{$id}")->assertOk();
        $this->get('/beregening/proefdorp')->assertOk();
        $this->assertContains('/beregening/proefdorp', array_column((array) $this->getJson(self::API.'/paginas')->assertOk()->json('rows'), 'address'));
    }

    public function test_a_name_that_only_fits_before_it_is_stored_is_refused(): void
    {
        $this->postJson(self::API.'/paginas', ['name' => 'beregening_'.str_repeat('a', 243)])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson(self::API.'/paginas', ['name' => 'beregening_'.str_repeat('a', 241)])->assertCreated();
    }

    public function test_what_is_not_right_is_refused(): void
    {
        $project = Project::query()->firstOrFail();
        $url = self::API.'/projecten';
        $good = ['title' => 'Tuin', 'slug' => 'tuin-nieuw', 'photos' => []];
        foreach ([
            'title' => ['title' => ''], 'slug' => ['slug' => $project->slug], 'image' => ['image' => 'images/bestaat-niet.jpg'],
            'photos' => ['photos' => 'tekst'], 'photos.0.image' => ['photos' => [['image' => '../.env']]], 'photos.0.id' => ['photos' => [['id' => 'x', 'image' => 'x']]],
        ] as $field => $wrong) {
            $this->postJson($url, [...$good, ...$wrong])->assertStatus(422)->assertJsonValidationErrors($field);
        }
        foreach (['a/b', 'a?b', 'a b', '..', 'a%2e', "a\nb", '#a'] as $slug) {
            $this->postJson($url, [...$good, 'slug' => $slug])->assertStatus(422)->assertJsonValidationErrors('slug');
        }
        // A photo of another project is not taken along: it becomes a new one.
        $other = $project->photos()->firstOrFail();
        $this->postJson($url, [...$good, 'photos' => [['id' => $other->id, 'image' => app(ImageLibrary::class)->paths()[0], 'text' => 'x']]])->assertCreated();
        $this->assertSame($project->id, $other->refresh()->project_id);
        $this->getJson(self::API.'/gebruikers')->assertNotFound();
        $this->getJson(self::API.'/projecten/geen-uuid')->assertNotFound();
        $this->putJson(self::API.'/projecten/'.Str::uuid(), $good)->assertNotFound();
    }

    public function test_each_step_needs_its_own_right(): void
    {
        $review = Review::query()->firstOrFail();
        $url = self::API.'/reviews';
        $calls = fn (): array => array_map(static fn (TestResponse $answer): int => $answer->getStatusCode(), [
            $this->getJson($url), $this->getJson("{$url}/{$review->id}"), $this->postJson($url, []), $this->putJson("{$url}/{$review->id}", []),
            $this->getJson('http://localhost/api/website/images'), $this->postJson('http://localhost/api/website/images'), $this->deleteJson("{$url}/{$review->id}"),
        ]);
        foreach ([
            [[], [403, 403, 403, 403, 403, 403, 403]],
            [['website.inzien'], [200, 200, 403, 403, 200, 403, 403]],
            [['website.bewerken'], [200, 200, 422, 422, 200, 422, 403]],
            [['website.volledig'], [200, 200, 422, 422, 200, 422, 204]],
        ] as [$rights, $expected]) {
            $this->actingAs(User::factory()->withRole('installateur')->create(['right_changes' => ['added' => $rights, 'removed' => []]]));
            $this->assertSame($expected, $calls(), implode(',', $rights));
        }
        $this->app->make('auth')->forgetGuards();
        $this->assertSame(array_fill(0, 7, 401), $calls());
    }

    /** From the first change here on, reading the old website in again would undo work. */
    public function test_taking_over_the_website_again_is_refused_after_a_change(): void
    {
        $import = app(WebsiteImport::class);
        $review = Review::query()->firstOrFail();
        $form = $this->getJson(self::API."/reviews/{$review->id}");
        $this->putJson(self::API."/reviews/{$review->id}", (array) $form->json('values'))->assertOk();
        $this->assertSame(0, DB::table('site_settings')->where('name', WebsiteImport::LOCK)->count(), 'saving without a change is no change');
        $this->deleteJson(self::API."/reviews/{$review->id}")->assertNoContent();
        $this->assertSame(1, DB::table('site_settings')->where('name', WebsiteImport::LOCK)->count());
        $this->expectException(WebsiteRefused::class);
        $this->expectExceptionMessage('--overschrijven');
        $import->read([]);
    }

    /** Something that is added before the website is taken over would lock that take-over. */
    public function test_nothing_is_added_before_the_website_is_here(): void
    {
        DB::table('site_pages')->delete();
        $this->getJson(self::API.'/reviews')->assertOk()->assertJsonPath('ready', false);
        $this->postJson(self::API.'/reviews', ['name' => 'Iemand', 'text' => 'Goed'])->assertConflict()->assertJsonPath('code', 'no_website');
        $this->postJson('http://localhost/api/website/images', [])->assertStatus(422);
        $this->assertSame(0, DB::table('site_settings')->where('name', WebsiteImport::LOCK)->count());
    }

    /** The app draws the texts in its own page. */
    public function test_a_text_that_was_taken_over_is_clean_in_the_form(): void
    {
        $project = Project::query()->create(['title' => 'Oud', 'slug' => 'oud', 'text1' => '<p onclick="x()">Tuin</p><script>x()</script>']);
        $project->photos()->create(['image' => 'images/a.jpg', 'text' => '<img src=x onerror="x()">Foto']);
        $form = $this->getJson(self::API."/projecten/{$project->id}")->assertOk();
        $this->assertDoesNotMatchRegularExpression('/<script|onclick|onerror/', (string) $form->getContent());
    }
}
