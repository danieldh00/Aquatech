<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\SearchConsole\SearchConsoleUpdate;
use App\Domains\Website\SearchConsole\SearchPages;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** Google Search Console in the Hub (Melding: TAK-0635). */
final class WebsiteSearchConsoleTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string EMAIL = 'website@aquatech-zoek-1.iam.gserviceaccount.com';

    private const string DOMAIN = 'sc-domain:aquatechservice.nl';

    private const string CONNECT = 'http://localhost/api/website/connections/google';

    private const string FIGURES = 'http://localhost/api/website/figures/google';

    private const string API = 'https://searchconsole.googleapis.com/';

    private static string $key = '';

    private static string $public = '';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $pair = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($pair);
        openssl_pkey_export($pair, $key);
        $details = openssl_pkey_get_details($pair);
        self::assertIsString($key);
        self::assertIsArray($details);
        self::assertIsString($details['key']);
        [self::$key, self::$public] = [$key, $details['key']];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_the_key_is_tried_and_kept_encrypted_and_never_shown(): void
    {
        $this->fakeGoogle([]);

        $this->upload(['client_email' => self::EMAIL, 'private_key' => self::$key, 'token_uri' => 'https://elders.example/token'])->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            [$head, $claim, $signature] = explode('.', self::text($request['assertion']));
            $decode = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);
            $claims = (array) json_decode($decode($claim), true);

            return $request->url() === 'https://oauth2.googleapis.com/token'
                && openssl_verify("{$head}.{$claim}", $decode($signature), self::$public, OPENSSL_ALGO_SHA256) === 1
                && $claims['iss'] === self::EMAIL
                && $claims['aud'] === 'https://oauth2.googleapis.com/token'
                && $claims['scope'] === 'https://www.googleapis.com/auth/webmasters.readonly';
        });
        $this->assertSame(self::$key, app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_KEY));
        $this->assertStringNotContainsString('PRIVATE KEY', (string) json_encode(DB::table('site_settings')->get()));
        $this->getJson('http://localhost/api/website/connections')->assertDontSee('PRIVATE KEY')->assertJsonPath('google.email', self::EMAIL)->assertJsonPath('google.site', '');
    }

    /** @param  array<string, mixed>  $content */
    #[TestWith([[]])]
    #[TestWith([['client_email' => 'iemand@example.com', 'private_key' => 'sleutel']])]
    #[TestWith([['client_email' => self::EMAIL, 'private_key' => 'file:///etc/passwd']])]
    #[TestWith([['client_email' => self::EMAIL, 'private_key' => '-----BEGIN PRIVATE KEY-----']])]
    public function test_another_file_is_refused(array $content): void
    {
        $this->upload($content)->assertJsonValidationErrors('key');
        Http::assertNothingSent();
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_EMAIL));
    }

    public function test_a_key_that_google_does_not_know_is_not_kept(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400)]);
        $this->upload(['client_email' => self::EMAIL, 'private_key' => self::$key])->assertJsonValidationErrors(['key' => 'Google kent deze sleutel niet of niet meer. Maak een nieuwe.']);
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_KEY));
    }

    public function test_it_takes_the_property_of_the_whole_domain(): void
    {
        $this->connected('');
        $this->fakeGoogle(['webmasters/v3/sites' => ['siteEntry' => [
            ['siteUrl' => 'https://aquatechservice.nl/', 'permissionLevel' => 'siteFullUser'],
            ['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner'],
            ['siteUrl' => self::DOMAIN, 'permissionLevel' => 'siteFullUser'],
        ]]]);
        $this->postJson(self::CONNECT)->assertOk();
        $this->assertSame(self::DOMAIN, app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_SITE));

        $this->deleteJson(self::CONNECT);
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_KEY));
    }

    public function test_without_access_the_site_proves_itself_with_a_file(): void
    {
        $this->connected('');
        $file = 'google12cfc68677988bb4.html';
        $steps = [];
        Http::fake(function (Request $request) use ($file, &$steps) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                $claim = (array) json_decode((string) base64_decode(strtr(explode('.', self::text($request['assertion']))[1], '-_', '+/'), true), true);

                return Http::response(['access_token' => str_contains(self::text($claim['scope']), 'verify_only') ? 'owner' : 'token']);
            }
            $step = $request->method().' '.$request->url();
            $steps[] = $step;
            self::assertSame([$request->method() === 'GET' ? 'Bearer token' : 'Bearer owner'], $request->header('Authorization'));
            $site = ['type' => 'SITE', 'identifier' => 'https://aquatechservice.nl/'];
            if (str_ends_with($step, '/token')) {
                self::assertSame(['site' => $site, 'verificationMethod' => 'FILE'], $request->data());

                return Http::response(['method' => 'FILE', 'token' => $file]);
            }
            if (str_contains($step, 'webResource')) {
                // At this moment Google reads the file.
                self::assertSame($file, app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_FILE));
                self::assertSame(['site' => $site], $request->data());

                return Http::response(['id' => 'https%3A%2F%2Faquatechservice.nl%2F']);
            }

            // Google expects no body here.
            self::assertSame('', $request->method() === 'PUT' ? $request->body() : '');

            return $request->method() === 'PUT' ? Http::response('', 204) : Http::response(['siteEntry' => [['siteUrl' => self::DOMAIN, 'permissionLevel' => 'siteUnverifiedUser']]]);
        });

        $this->postJson(self::CONNECT)->assertOk();

        $this->assertSame([
            'GET '.self::API.'webmasters/v3/sites',
            'POST https://www.googleapis.com/siteVerification/v1/token',
            'POST https://www.googleapis.com/siteVerification/v1/webResource?verificationMethod=FILE',
            'PUT '.self::API.'webmasters/v3/sites/https%3A%2F%2Faquatechservice.nl%2F',
        ], $steps);
        $this->assertSame('https://aquatechservice.nl/', app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_SITE));
        $this->get('/'.$file)->assertOk()->assertContent("google-site-verification: {$file}");
        $this->get('/google00000.html')->assertNotFound();

        // A new key of the same account keeps the proof, without the connection it is gone.
        $this->upload(['client_email' => self::EMAIL, 'private_key' => self::$key]);
        $this->get('/'.$file)->assertOk();
        $this->deleteJson(self::CONNECT);
        $this->get('/'.$file)->assertNotFound();
    }

    public function test_another_server_does_not_try_to_prove_the_site(): void
    {
        $this->connected('');
        $this->fakeGoogle(['webmasters/v3/sites' => []]);
        config(['website.hosts' => ['test.example.com']]);
        $this->postJson(self::CONNECT)->assertJsonValidationErrors('site');
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_FILE));
    }

    /** @param  array<string, mixed>  $answer */
    #[TestWith([403, ['error' => ['errors' => [['reason' => 'accessNotConfigured']]]], 'De Site Verification API staat uit in het project bij Google Cloud. Net aangezet? Wacht dan een paar minuten.'])]
    #[TestWith([200, ['token' => '../login'], 'Google gaf een fout (200). Probeer het later opnieuw.'])]
    #[TestWith([200, ['token' => 'google12.html'], 'Google kon https://aquatechservice.nl/google12.html niet controleren. Probeer het over een paar minuten opnieuw.'])]
    public function test_a_proof_that_fails_is_explained(int $status, array $answer, string $text): void
    {
        $this->connected('');
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'*' => Http::response([]),
            '*/siteVerification/v1/token' => Http::response($answer, $status),
            '*/siteVerification/v1/webResource*' => Http::response(['error' => ['message' => 'The necessary verification token could not be found on your site.']], 400),
        ]);
        $this->postJson(self::CONNECT)->assertJsonValidationErrors(['site' => $text]);
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::SEARCH_SITE));
    }

    public function test_the_figures_are_kept(): void
    {
        Date::setTestNow('2026-12-29 12:00:00');
        $this->connected();
        $site = 'webmasters/v3/sites/'.rawurlencode(self::DOMAIN);
        $row = static fn (string $name, int $clicks, int $impressions, float $position): array => ['keys' => [$name], 'clicks' => $clicks, 'impressions' => $impressions, 'ctr' => 0.1, 'position' => $position];
        $this->fakeGoogle([
            "{$site}/searchAnalytics/query" => static fn (Request $request): array => match ($request['dimensions'] ?? null) {
                ['query'] => $request['endDate'] !== '2026-12-26' ? [] : ['rows' => [$row('beregening', 5, 80, 6.04)]],
                ['page'] => ['rows' => [
                    $row('https://www.aquatechservice.nl/contact', 1, 10, 4),
                    $row('https://aquatechservice.nl/', 3, 20, 2),
                    $row('https://aquatechservice.nl/Contact/', 4, 30, 8),
                    $row('https://winkel.aquatechservice.nl/', 9, 90, 1),
                    // Google shows an old address for a while after the page went to /beregening/.
                    $row("https://aquatechservice.nl/hvtberegening/'t%20harde", 1, 10, 6),
                    $row('https://aquatechservice.nl/beregening/t-harde', 1, 5, 6),
                ]],
                default => $request['endDate'] === '2026-12-26' ? ['rows' => [['clicks' => 12, 'impressions' => 340, 'position' => 7.26]]] : [],
            },
            "{$site}/sitemaps" => ['sitemap' => [['path' => 'https://aquatechservice.nl/sitemap.xml', 'lastDownloaded' => '2026-12-27T23:30:00.123456789Z', 'isPending' => false, 'errors' => '0', 'warnings' => '2']]],
        ]);

        $this->getJson(self::FIGURES)->assertOk()
            ->assertJsonPath('report.from', '29-11-2026')->assertJsonPath('report.until', '26-12-2026')
            ->assertJsonPath('report.now', ['clicks' => 12, 'impressions' => 340, 'position' => 7.3])
            ->assertJsonPath('report.before.impressions', 0)
            ->assertJsonPath('report.queries.0.name', 'beregening')->assertJsonPath('report.queries.0.page', '/diensten/beregening-voor-tuin')->assertJsonMissingPath('report.searches')
            ->assertJsonPath('report.pages', [
                ['name' => '/contact', 'clicks' => 5, 'impressions' => 40, 'position' => 7],
                ['name' => '/', 'clicks' => 3, 'impressions' => 20, 'position' => 2],
                ['name' => '/beregening/t-harde', 'clicks' => 2, 'impressions' => 15, 'position' => 6],
            ])
            ->assertJsonPath('report.sitemaps.0.read', '28-12-2026')->assertJsonPath('report.sitemaps.0.warnings', 2);
        // The period before ends the day before this one starts.
        Http::assertSent(static fn (Request $request): bool => ($request['startDate'] ?? null) === '2026-11-01' && $request['endDate'] === '2026-11-28');
        Http::assertSentCount(8);

        $this->getJson(self::FIGURES)->assertJsonPath('report.now.clicks', 12);
        Http::assertSentCount(8);
    }

    /** @param  array<string, mixed>  $error */
    #[TestWith([403, ['details' => [['reason' => 'SERVICE_DISABLED']]], 'API staat uit'])]
    #[TestWith([403, ['errors' => [['reason' => 'forbidden']]], 'mag dit niet zien'])]
    #[TestWith([429, [], 'even geen vragen'])]
    #[TestWith([500, [], 'fout (500)'])]
    public function test_a_refusal_is_explained_and_not_kept(int $status, array $error, string $text): void
    {
        $this->connected();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'*' => Http::response(['error' => $error], $status),
        ]);
        foreach ([8, 16] as $sent) {
            $this->getJson(self::FIGURES)->assertOk()->assertJsonPath('report', null)->assertJsonPath('error', static fn (string $message): bool => str_contains($message, $text));
            Http::assertSentCount($sent);
        }
    }

    public function test_the_index_is_asked_in_groups_until_every_page_has_an_answer(): void
    {
        $this->connected();
        /** @var list<string> $asked */
        $asked = [];
        $this->fakeGoogle(['v1/urlInspection/index:inspect' => static function (Request $request) use (&$asked): array {
            $asked[] = $url = self::text($request['inspectionUrl']);

            return ['inspectionResult' => ['indexStatusResult' => $url === 'https://aquatechservice.nl/contact'
                ? ['verdict' => 'NEUTRAL', 'coverageState' => 'Gecrawld, momenteel niet geïndexeerd']
                : ['verdict' => 'PASS', 'coverageState' => 'Ingediend en geïndexeerd', 'lastCrawlTime' => '2026-12-01T10:00:00Z']]];
        }]);
        $total = count(app(SearchPages::class)->all());
        $this->assertGreaterThan(100, $total);

        $this->postJson(self::FIGURES.'/index')->assertExactJson(['left' => $total - 10]);
        for ($left = $total - 10; $left > 0; $left -= 10) {
            $this->postJson(self::FIGURES.'/index')->assertExactJson(['left' => max(0, $left - 10)]);
        }

        $this->assertCount($total, array_unique($asked));
        $this->assertContains('https://aquatechservice.nl/', $asked);
        $this->assertContains('https://aquatechservice.nl/diensten/water-&-pomptechniek', $asked);
        foreach ($asked as $url) {
            $this->assertMatchesRegularExpression('/^[\x21-\x7e]+$/', $url);
        }
        // Pages that only redirect or need a login are no pages of Google.
        $this->assertSame([], array_intersect(['https://aquatechservice.nl/login', 'https://aquatechservice.nl/quotation'], $asked));
        $number = array_search('/contact', array_keys(app(SearchPages::class)->all()), true);
        $this->getJson(self::FIGURES)->assertJsonPath("pages.{$number}.index", ['indexed' => false, 'state' => 'Gecrawld, momenteel niet geïndexeerd', 'crawled' => null]);

        // Everything is fresh now.
        $this->postJson(self::FIGURES.'/index')->assertExactJson(['left' => 0]);
        $this->assertCount($total, $asked);
    }

    public function test_one_page_without_an_answer_does_not_stop_the_others(): void
    {
        $this->connected();
        $total = count(app(SearchPages::class)->all());
        $number = 0;
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'*' => static function () use (&$number) {
                return $number++ === 0 ? Http::response([], 500) : Http::response(['inspectionResult' => []]);
            },
        ]);
        $this->postJson(self::FIGURES.'/index')->assertExactJson(['left' => $total - 9]);
    }

    public function test_the_background_submits_the_sitemap_once_and_asks_for_every_page(): void
    {
        $this->connected();
        $sitemap = 'webmasters/v3/sites/'.rawurlencode(self::DOMAIN).'/sitemaps/'.rawurlencode('https://aquatechservice.nl/sitemap.xml');
        $submitted = $asked = 0;
        $this->fakeGoogle([
            $sitemap => static function (Request $request) use (&$submitted): array {
                self::assertSame(['PUT', ''], [$request->method(), $request->body()]);
                $submitted++;

                return [];
            },
            'v1/urlInspection/index:inspect' => static function () use (&$asked): array {
                $asked++;

                return ['inspectionResult' => ['indexStatusResult' => ['verdict' => 'PASS']]];
            },
        ]);
        $total = count(app(SearchPages::class)->all());

        app(SearchConsoleUpdate::class)->run();
        $this->assertSame([1, $total], [$submitted, $asked]);
        $this->getJson(self::FIGURES)->assertJsonPath('site', self::DOMAIN)->assertJsonPath('checked', is_string(...));

        app(SearchConsoleUpdate::class)->run();
        $this->assertSame([1, $total], [$submitted, $asked]);

        // Another list of pages.
        Cache::forever('search-console.sitemap.'.app(Tenancy::class)->id(), 'old');
        app(SearchConsoleUpdate::class)->run();
        $this->assertSame([2, $total], [$submitted, $asked]);
    }

    public function test_a_refused_sitemap_does_not_stop_the_index(): void
    {
        $this->connected();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'token']),
            self::API.'webmasters/*' => Http::response([], 403),
            self::API.'v1/*' => Http::response(['inspectionResult' => []]),
        ]);
        app(SearchConsoleUpdate::class)->run();
        $this->assertNull(Cache::get('search-console.sitemap.'.app(Tenancy::class)->id()));
        $this->getJson(self::FIGURES)->assertJsonPath('checked', is_string(...));
    }

    #[TestWith(['test.example.com', self::DOMAIN])]
    #[TestWith(['aquatechservice.nl', ''])]
    public function test_the_background_does_nothing_on_a_test_site_or_without_a_connection(string $host, string $site): void
    {
        config(['website.hosts' => [$host]]);
        $this->connected($site);
        app(SearchConsoleUpdate::class)->run();
        Http::assertNothingSent();
    }

    private static function text(mixed $value): string
    {
        self::assertIsString($value);

        return $value;
    }

    private function connected(string $site = self::DOMAIN): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::SEARCH_EMAIL => self::EMAIL, WebsiteSettings::SEARCH_KEY => self::$key, WebsiteSettings::SEARCH_SITE => $site]);
    }

    /** @param  array<string, mixed>  $content
     * @return TestResponse<Response>
     */
    private function upload(array $content): TestResponse
    {
        return $this->putJson(self::CONNECT, ['key' => json_encode($content, JSON_THROW_ON_ERROR)]);
    }

    /** @param  array<string, array<mixed>|\Closure(Request): array<mixed>>  $answers  By the path after the host */
    private function fakeGoogle(array $answers): void
    {
        Http::fake(static function (Request $request) use ($answers) {
            if ($request->url() === 'https://oauth2.googleapis.com/token') {
                return Http::response(['access_token' => 'token']);
            }
            $answer = $answers[substr($request->url(), strlen(self::API))] ?? null;
            self::assertNotNull($answer, $request->url());
            self::assertSame(['Bearer token'], $request->header('Authorization'));

            return Http::response(is_array($answer) ? $answer : $answer($request));
        });
    }
}
