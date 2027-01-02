<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Website\Pages\PageCache;
use App\Domains\Website\Statistics\ContactClick;
use App\Domains\Website\Statistics\CookieAnswer;
use App\Domains\Website\Statistics\PageView;
use App\Domains\Website\Statistics\Source;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\RedirectController;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** What somebody can do without a login, on purpose and without end (ADR 0196). */
final class WebsiteAbuseTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    /**
     * The public addresses that do not come from the page cache, each with the test that asks too much of it. A new one belongs
     * here with a test of its own.
     */
    private const array TESTED = [
        'bezoek' => 'test_the_visit_count_does_not_grow_with_made_up_visits',
        'keuze' => 'test_the_cookie_count_does_not_grow_with_made_up_answers',
        'contactwijze' => 'test_the_count_of_calls_does_not_grow_with_made_up_clicks',
        'contact/vraag/indienen' => 'test_the_contact_form_has_a_limit_for_everybody_together',
        'concept/{page}' => 'test_a_made_up_link_to_a_draft_costs_no_query',
        'contact/adres' => 'test_looking_up_addresses_has_a_limit_for_everybody_together',
        'storage/images/{file}' => 'test_made_up_requests_leave_nothing_in_the_cache',
        'storage/mail-logo/{hash}.png' => 'test_made_up_logos_are_cheap_and_leave_nothing_in_the_cache',
        '{file}' => 'test_made_up_requests_leave_nothing_in_the_cache',
        '{anything}' => 'test_made_up_requests_leave_nothing_in_the_cache',
        'hvtberegening/{slug}' => 'test_made_up_old_addresses_are_cheap_and_never_lead_to_another_site',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Http::preventStrayRequests();
    }

    public function test_every_public_address_with_work_behind_it_has_a_test_here(): void
    {
        $open = [];
        foreach ($this->publicRoutes() as $route) {
            if (ltrim((string) $route->getControllerClass(), '\\') === RedirectController::class) {
                continue;
            }
            if (array_diff($route->methods(), ['GET', 'HEAD']) !== [] || ! in_array(PageCache::class, $route->gatherMiddleware(), true)) {
                $open[] = $route->uri();
            }
        }
        $this->assertEqualsCanonicalizing(array_keys(self::TESTED), array_values(array_unique($open)));
        foreach (self::TESTED as $test) {
            $this->assertTrue(method_exists($this, $test), $test);
        }
    }

    public function test_a_made_up_link_to_a_draft_costs_no_query(): void
    {
        DB::enableQueryLog();
        foreach (['', '?signature=x', '?expires=99999999999&signature='.str_repeat('a', 64)] as $query) {
            $this->get('/concept/'.Str::uuid7().$query)->assertForbidden();
        }
        $this->assertSame([], DB::getQueryLog());
        for ($i = 0; $i < 57; $i++) {
            $this->get('/concept/x')->assertForbidden();
        }
        $this->get('/concept/x')->assertTooManyRequests();
    }

    public function test_the_visit_count_does_not_grow_with_made_up_visits(): void
    {
        for ($i = 0; $i < 100; $i++) {
            $this->visitor($i)->withHeader('User-Agent', "Mozilla/5.0 {$i}")
                ->post('/bezoek', ['path' => '/'.Str::random(), 'from' => 'https://'.Str::random().'.example/', 'campaign' => Str::random()])
                ->assertNoContent();
        }
        $this->assertGreaterThan(0, PageView::query()->count());
        $this->assertLessThanOrEqual(count(Source::cases()) + 1, PageView::query()->count());
    }

    public function test_the_contact_form_has_a_limit_for_everybody_together(): void
    {
        Mail::fake();
        $form = ['first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'bezoeker@example.com', 'message' => 'Vraag'];
        for ($i = 0; $i < 300; $i++) {
            $this->visitor($i)->postJson('/contact/vraag/indienen', $form)->assertOk();
        }
        $this->visitor(300)->postJson('/contact/vraag/indienen', $form)->assertTooManyRequests();
        $this->assertSame(300, Inquiry::query()->count());
    }

    public function test_looking_up_addresses_has_a_limit_for_everybody_together(): void
    {
        Http::fake(['https://api.pdok.nl/*' => Http::response(['response' => ['docs' => []]])]);
        for ($i = 0; $i < 610; $i++) {
            $this->visitor($i)->getJson('/contact/adres?postcode=1234AB&house_number='.($i + 1))->assertStatus($i < 600 ? 200 : 429);
        }
        Http::assertSentCount(600);
    }

    public function test_the_cookie_count_does_not_grow_with_made_up_answers(): void
    {
        $browser = ['User-Agent' => 'Mozilla/5.0 Chrome/140.0'];
        for ($i = 0; $i < 50; $i++) {
            $this->visitor($i)->post('/keuze', ['event' => Str::random(), 'day' => Str::random()], $browser)->assertNoContent();
            // One IPv6 network is one visitor.
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:1::'.dechex($i + 1)])->post('/keuze', ['event' => 'agreed'], $browser)->assertNoContent();
        }
        $this->assertSame([20], CookieAnswer::query()->pluck('times')->all());
    }

    public function test_the_count_of_calls_does_not_grow_with_made_up_clicks(): void
    {
        $browser = ['User-Agent' => 'Mozilla/5.0 Chrome/140.0'];
        for ($i = 0; $i < 50; $i++) {
            $this->visitor($i)->post('/contactwijze', ['event' => Str::random(), 'day' => Str::random()], $browser)->assertNoContent();
            // One IPv6 network is one visitor.
            $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:0:1::'.dechex($i + 1)])->post('/contactwijze', ['event' => 'phone'], $browser)->assertNoContent();
        }
        $this->assertSame([10], ContactClick::query()->pluck('times')->all());
    }

    public function test_made_up_requests_leave_nothing_in_the_cache(): void
    {
        $path = sys_get_temp_dir().'/abuse-'.bin2hex(random_bytes(4));
        config([
            'cache.default' => 'file', 'cache.stores.file.path' => "{$path}/data", 'cache.stores.file.lock_path' => "{$path}/locks",
            'cache.stores.website' => ['driver' => 'file', 'path' => "{$path}/pages"],
        ]);
        Cache::forgetDriver(['file', 'website']);
        try {
            $this->makeUpRequests();
            $before = count(File::allFiles($path));
            $this->assertGreaterThan(0, $before);
            $this->makeUpRequests();
            $this->assertCount($before, File::allFiles($path));
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_made_up_logos_are_cheap_and_leave_nothing_in_the_cache(): void
    {
        $path = sys_get_temp_dir().'/abuse-'.bin2hex(random_bytes(4));
        config(['cache.default' => 'file', 'cache.stores.file.path' => "{$path}/data", 'cache.stores.file.lock_path' => "{$path}/locks"]);
        Cache::forgetDriver('file');
        try {
            // The first one may keep what every request needs.
            $this->get('/storage/mail-logo/'.sha1('0').'.png')->assertNotFound();
            $kept = File::isDirectory($path) ? count(File::allFiles($path)) : 0;
            for ($i = 1; $i <= 20; $i++) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $this->visitor($i)->get('/storage/mail-logo/'.sha1((string) $i).".png?{$i}")->assertNotFound();
                $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
            }
            $this->assertCount($kept, File::isDirectory($path) ? File::allFiles($path) : []);
        } finally {
            File::deleteDirectory($path);
        }
    }

    public function test_made_up_old_addresses_are_cheap_and_never_lead_to_another_site(): void
    {
        $long = str_repeat('a%25_', 300);
        foreach (['//evil.example', '%2F%2Fevil.example', '/%5Cevil.example', '%0d%0aSet-Cookie:%20a=b', 'https:%2F%2Fevil.example', $long, '%FF', 'zwolle%0d%0aX:%20y', 'zwolle?//evil.example', 'zwolle/..//evil.example'] as $made) {
            foreach (['hvtberegening', 'beregening'] as $folder) {
                DB::flushQueryLog();
                DB::enableQueryLog();
                $answer = $this->get("/{$folder}/{$made}");
                $this->assertLessThan(500, $answer->getStatusCode(), $made);
                // A real page takes 10, an address that is made up at most three.
                $this->assertLessThanOrEqual(12, count(DB::getQueryLog()), $made);
                $to = $answer->headers->get('Location') ?? '/';
                $this->assertMatchesRegularExpression('~^/(?![/\\\\])[^\s]*$~D', str_replace('http://website.test', '', $to), $made);
                $this->assertFalse($answer->headers->has('X'));
            }
        }
    }

    /** Every public page, in ways that nobody can count: other parameters, questions, headers and ways to write the address. */
    private function makeUpRequests(): void
    {
        $manifest = public_path('build/manifest.json');
        $visit = ['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifest) ? (string) hash_file('xxh128', $manifest) : ''];
        $uris = ['/'.Arr::first(app(PageCache::class)->knownPaths(), static fn (string $path): bool => str_starts_with($path, 'beregening/'))];
        foreach ($this->publicRoutes() as $route) {
            if (in_array('GET', $route->methods(), true)) {
                $uris[] = '/'.ltrim(str_replace(['{file}', '{slug}', '{anything}'], [Str::random(12).'.png', Str::random(12), Str::random(12)], $route->uri()), '/');
            }
        }
        foreach ($uris as $uri) {
            $random = Str::random(12);
            // One letter as %xx, another one each time, and capitals in the last part.
            $letters = array_keys(array_filter(str_split($uri), ctype_alpha(...)));
            $at = $letters === [] ? null : $letters[array_rand($letters)];
            $encoded = $at === null ? $uri : substr_replace($uri, '%'.bin2hex($uri[$at]), $at, 1);
            $last = basename($uri);
            $capitals = substr($uri, 0, -strlen($last)).implode('', array_map(static fn (string $letter): string => random_int(0, 1) === 1 ? strtoupper($letter) : $letter, str_split($last)));
            foreach ([$uri, "{$uri}?{$random}", $encoded, $capitals, "{$uri}/", "/{$uri}"] as $address) {
                $this->flushHeaders()->get($address);
                $this->get('http://aquatechservice.nl:'.random_int(1000, 9000).'/over-ons', $visit);
                $this->get($address, [...$visit, 'X-Forwarded-Host' => "{$random}.example", 'Accept-Language' => $random]);
                $this->get($address, [...$visit, 'X-Inertia-Partial-Component' => $random, 'X-Inertia-Partial-Data' => $random]);
            }
        }
    }

    /** @return list<Route> */
    private function publicRoutes(): array
    {
        // Makes the groups of middleware.
        $this->app->make(Kernel::class);

        return array_values(array_filter(
            $this->app->make(Router::class)->getRoutes()->getRoutes(),
            static fn (Route $route): bool => $route->getDomain() === 'website.test',
        ));
    }

    /** Another visitor for each number. */
    private function visitor(int $number): static
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '198.18.'.intdiv($number, 200).'.'.($number % 200 + 1)]);
    }
}
