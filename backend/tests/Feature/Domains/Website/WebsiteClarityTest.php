<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Clarity\ClarityDay;
use App\Domains\Website\Clarity\ClarityUpdate;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** The figures of Microsoft Clarity in the Hub (Melding: TAK-0635). */
final class WebsiteClarityTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string CONNECT = 'http://localhost/api/website/connections/clarity';

    private const string FIGURES = 'http://localhost/api/website/figures/clarity';

    private const string TOKEN = 'aaa.bbb-1.ccc_2';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->admin()->create());
        // Just after midnight in the Netherlands.
        $this->travelTo('2027-03-09 23:10:00');
    }

    public function test_a_token_that_works_is_kept_encrypted_and_not_shown(): void
    {
        $this->clarity();
        $this->putJson(self::CONNECT, ['token' => ' '.self::TOKEN.' '])->assertOk()->assertJsonPath('clarity.sessions', 40);
        Http::assertSent(static fn (Request $sent): bool => $sent->hasHeader('Authorization', 'Bearer '.self::TOKEN) && str_ends_with($sent->url(), '?numOfDays=3'));

        $this->assertSame(self::TOKEN, app(WebsiteSettings::class)->get(WebsiteSettings::CLARITY_TOKEN));
        $this->assertStringNotContainsString(self::TOKEN, (string) json_encode(DB::table('site_settings')->get()));
        $this->getJson('http://localhost/api/website/connections')->assertDontSee(self::TOKEN)->assertJsonPath('clarity.connected', true);

        $this->deleteJson(self::CONNECT)->assertOk();
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::CLARITY_TOKEN));
    }

    public function test_a_refused_token_is_not_kept(): void
    {
        Http::fake(['https://www.clarity.ms/*' => Http::response('', 401)]);
        $this->putJson(self::CONNECT, ['token' => self::TOKEN])->assertJsonValidationErrors(['token' => 'Clarity weigert het token. Maak in Clarity een nieuw token en vul het hier in.']);
        $this->putJson(self::CONNECT, ['token' => 'geen token'])->assertJsonValidationErrors('token');
        Http::assertSentCount(1);
        $this->assertSame('', app(WebsiteSettings::class)->get(WebsiteSettings::CLARITY_TOKEN));
    }

    /** @return array<string, array{list<mixed>}> */
    public static function quiet(): array
    {
        return [
            'nothing' => [[]],
            'no rows' => [[['metricName' => 'Traffic', 'information' => []]]],
            // What Clarity really answered for a project without visits, on 2026-12-29.
            'zero and null' => [[
                ...array_map(static fn (string $name): array => ['metricName' => $name, 'information' => [
                    ['sessionsCount' => 0, 'sessionsWithMetricPercentage' => 0, 'sessionsWithoutMetricPercentage' => 100, 'pagesViews' => 0, 'subTotal' => 0],
                ]], ['DeadClickCount', 'ExcessiveScroll', 'RageClickCount', 'QuickbackClick', 'ScriptErrorCount', 'ErrorClickCount']),
                ['metricName' => 'ScrollDepth', 'information' => [['averageScrollDepth' => null]]],
                ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => 0, 'totalBotSessionCount' => 0, 'distinctUserCount' => 0, 'pagesPerSessionPercentage' => null]]],
                ['metricName' => 'EngagementTime', 'information' => [['totalTime' => null, 'activeTime' => null]]],
                ...array_map(static fn (string $name): array => ['metricName' => $name, 'information' => []], ['Browser', 'Device', 'OS', 'Country', 'PageTitle', 'ReferrerUrl', 'PopularPages']),
            ]],
            'only other parts' => [[['metricName' => 'Browser', 'information' => [['name' => 'x']]]]],
        ];
    }

    /** @param  list<mixed>  $answer */
    #[DataProvider('quiet')]
    public function test_a_new_project_without_figures_can_be_connected(array $answer): void
    {
        Http::fake(['https://www.clarity.ms/*' => Http::response($answer)]);
        $this->putJson(self::CONNECT, ['token' => self::TOKEN])->assertOk()->assertJsonPath('clarity.sessions', 0);
        $this->travelTo('2027-03-10 23:10:00');
        app(ClarityUpdate::class)->run();
        $this->assertSame(0, ClarityDay::query()->sole()->sessions);
    }

    public function test_the_first_figures_come_after_midnight_and_belong_to_the_right_day(): void
    {
        $this->clarity();
        $this->travelTo('2027-03-10 19:00:00');
        $this->putJson(self::CONNECT, ['token' => self::TOKEN])->assertOk();
        foreach (['2027-03-10 19:10:00', '2027-03-10 22:55:00'] as $sameDay) {
            $this->travelTo($sameDay);
            app(ClarityUpdate::class)->run();
        }
        $this->assertSame(0, ClarityDay::query()->count());

        $this->travelTo('2027-03-10 23:05:00');
        app(ClarityUpdate::class)->run();
        $this->assertSame(['2027-03-10'], ClarityDay::query()->distinct()->pluck('day')->all());
    }

    /** The pages under /hvtberegening/ went to /beregening/. */
    public function test_a_page_keeps_the_figures_of_its_old_address(): void
    {
        $day = ['seconds' => 30, 'dead_clicks' => 1, 'rage_clicks' => 0, 'quick_backs' => 2, 'errors' => 0];
        foreach ([
            ['day' => '2027-03-08', 'path' => '/hvtberegening/zwolle', 'sessions' => 1, 'scroll' => 40, ...$day],
            ['day' => '2027-03-09', 'path' => '/beregening/zwolle', 'sessions' => 2, 'scroll' => 110, ...$day],
            ['day' => '2027-03-09', 'path' => '/contact', 'sessions' => 2, 'scroll' => 100, ...$day],
        ] as $row) {
            ClarityDay::query()->create($row);
        }
        $this->getJson(self::FIGURES)->assertOk()->assertJsonCount(2, 'pages')
            ->assertJsonPath('pages.0', ['path' => '/beregening/zwolle', 'sessions' => 3, 'scroll' => 0.5, 'seconds' => 20, 'dead_clicks' => 2, 'rage_clicks' => 0, 'quick_backs' => 4, 'errors' => 0])
            ->assertJsonPath('pages.1.path', '/contact');
    }

    public function test_a_day_is_kept_once_and_shown(): void
    {
        $this->clarity();
        app(WebsiteSettings::class)->save([WebsiteSettings::CLARITY_TOKEN => self::TOKEN]);
        app(ClarityUpdate::class)->run();
        Cache::forget('clarity.asked.'.app(Tenancy::class)->id());
        app(ClarityUpdate::class)->run();
        Http::assertSentCount(2);
        $this->assertSame(['2027-03-09'], ClarityDay::query()->distinct()->pluck('day')->all());

        $this->getJson(self::FIGURES)->assertOk()
            ->assertJsonPath('since', '09-03-2027')
            // The sample leaves these three out.
            ->assertJsonPath('error', 'Clarity gaf niet alles. Wat ontbrak, telt hieronder als nul: RageClickCount, QuickbackClick, ScriptErrorCount.')
            ->assertJsonPath('site', ['path' => '*', 'sessions' => 40, 'scroll' => 0.5, 'seconds' => 60, 'dead_clicks' => 10, 'rage_clicks' => 0, 'quick_backs' => 0, 'errors' => 0])
            // The two addresses of the homepage are one page.
            ->assertJsonPath('pages.0', ['path' => '/', 'sessions' => 30, 'scroll' => 0.7, 'seconds' => 10, 'dead_clicks' => 5, 'rage_clicks' => 0, 'quick_backs' => 0, 'errors' => 0])
            ->assertJsonPath('pages.1.path', '')->assertJsonCount(2, 'pages');
    }

    public function test_a_failure_is_shown_and_not_asked_again_at_once(): void
    {
        Http::fake(['https://www.clarity.ms/*' => Http::sequence()->push('', 500)->push([['naam' => 'geheim', 'https://x.nl/' => ['aantal' => 3]]])]);
        app(WebsiteSettings::class)->save([WebsiteSettings::CLARITY_TOKEN => self::TOKEN]);
        app(ClarityUpdate::class)->run();
        app(ClarityUpdate::class)->run();
        Http::assertSentCount(1);
        $this->getJson(self::FIGURES)->assertOk()->assertJsonPath('error', 'Clarity gaf een fout (500). Probeer het later opnieuw.');

        // Another kind of answer is no day with zero visits. Only its shape is shown.
        $this->travel(7)->hours();
        app(ClarityUpdate::class)->run();
        $this->assertSame('Clarity gaf een antwoord dat de website niet kent (status 200, vorm: [{naam: string, ?: {aantal: int}}]).', app(ClarityUpdate::class)->error());
        $this->assertSame(0, ClarityDay::query()->count());
    }

    public function test_nothing_is_asked_without_a_token(): void
    {
        app(ClarityUpdate::class)->run();
        Http::assertNothingSent();
        // Nor by a copy of the website: Clarity only answers ten questions a day.
        app(WebsiteSettings::class)->save([WebsiteSettings::CLARITY_TOKEN => self::TOKEN]);
        config(['website.hosts' => ['test.example.com']]);
        app(ClarityUpdate::class)->run();
        Http::assertNothingSent();
    }

    /** With the texts and numbers as Clarity mixes them. */
    private function clarity(): void
    {
        $row = static fn (string $sessions, int $percentage): array => ['sessionsCount' => $sessions, 'sessionsWithMetricPercentage' => $percentage, 'subTotal' => '9'];
        $home = ['Url' => 'https://aquatechservice.nl/'];
        $clicked = ['Url' => 'https://aquatechservice.nl/?gclid=abc'];
        $other = ['Url' => 'https://aquatechservice.nl/bestaat-niet'];
        $site = [
            ['metricName' => 'DeadClickCount', 'information' => [$row('40', 25)]],
            ['metricName' => 'ScrollDepth', 'information' => [['averageScrollDepth' => 50]]],
            ['metricName' => 'Traffic', 'information' => [['totalSessionCount' => '45', 'totalBotSessionCount' => '5']]],
            ['metricName' => 'EngagementTime', 'information' => [['totalTime' => '9000', 'activeTime' => '2400']]],
        ];
        $pages = [
            ['metricName' => 'DeadClickCount', 'information' => [[...$row('20', 25), ...$home], [...$row('10', 0), ...$clicked]]],
            ['metricName' => 'ScrollDepth', 'information' => [['averageScrollDepth' => 80, ...$home], ['averageScrollDepth' => 50, ...$clicked]]],
            ['metricName' => 'Traffic', 'information' => [
                ['totalSessionCount' => '20', 'totalBotSessionCount' => '0', ...$home],
                ['totalSessionCount' => '10', 'totalBotSessionCount' => '0', ...$clicked],
                ['totalSessionCount' => '1', 'totalBotSessionCount' => '0', ...$other],
            ]],
            ['metricName' => 'EngagementTime', 'information' => [['totalTime' => '400', 'activeTime' => '300', ...$home]]],
        ];
        Http::fake(['https://www.clarity.ms/export-data/api/v1/project-live-insights*' => static fn (Request $sent) => Http::response(isset($sent['dimension1']) ? $pages : $site)]);
    }
}
