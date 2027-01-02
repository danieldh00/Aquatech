<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\SearchConsole\WorkArea;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** Places where the company does not work do not count in the figures of Google (Melding: TAK-0635). */
final class WebsiteWorkAreaTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string SETTINGS = 'http://localhost/api/website/settings';

    private const string FIGURES = 'http://localhost/api/website/figures/google';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->admin()->create());
    }

    #[TestWith(['beregening zwolle', false])]
    #[TestWith(['beregening maastricht', true])]
    #[TestWith(['Beregening Den Haag', true])]
    #[TestWith(["waterbron 's-hertogenbosch", true])]
    #[TestWith(["beregening 't harde", false])]
    #[TestWith(['beregening bunschoten', false])]
    #[TestWith(['beregening tussen zwolle en maastricht', false])]
    #[TestWith(['beregening nieuw beerta', true])]
    #[TestWith(['tuinberegening aanleggen', false])]
    // Also places, but not here.
    #[TestWith(['beregening velden en weiden', false])]
    #[TestWith(['wat is het best voor een tuin', false])]
    #[TestWith(['waterput laten zetten', false])]
    #[TestWith(['pomp in houten kist', false])]
    #[TestWith(['last van pomp van de buren', false])]
    #[TestWith(['beregening onbekendeplaats', false])]
    // The exceptions.
    #[TestWith(['beregening goes', false])]
    #[TestWith(['beregening harderwijk', true])]
    #[TestWith(['beregening limburg', true])]
    #[TestWith(['', false])]
    public function test_which_searches_are_outside(string $search, bool $isOutside): void
    {
        $this->assertFalse(app(WorkArea::class)->isOutside($search), 'Without a distance every place counts.');
        app(WebsiteSettings::class)->save([WebsiteSettings::WORK_KM => '50', WebsiteSettings::WORK_ALSO => 'Goes', WebsiteSettings::WORK_NOT => "Harderwijk\nLimburg"]);
        $this->assertSame($isOutside, app(WorkArea::class)->isOutside($search));
    }

    public function test_the_screen_saves_only_what_it_knows(): void
    {
        $good = [WebsiteSettings::WORK_FROM => 'Nunspeet', WebsiteSettings::WORK_KM => '60', WebsiteSettings::WORK_ALSO => "Goes, Echt\n'T HARDE", WebsiteSettings::WORK_NOT => 'Limburg'];
        $this->save([...$good, WebsiteSettings::WORK_FROM => 'Nergenshuizen'])->assertJsonValidationErrors(WebsiteSettings::WORK_FROM);
        $this->save([...$good, WebsiteSettings::WORK_FROM => ''])->assertJsonValidationErrors(WebsiteSettings::WORK_FROM);
        $this->save([...$good, WebsiteSettings::WORK_ALSO => 'Zwole'])->assertJsonValidationErrors([WebsiteSettings::WORK_ALSO => 'Zwole staat niet in de lijst met Nederlandse woonplaatsen. Controleer de spelling.']);
        foreach (['0', '-5', '60 km', '401', '1.5'] as $km) {
            $this->save([...$good, WebsiteSettings::WORK_KM => $km])->assertJsonValidationErrors(WebsiteSettings::WORK_KM);
        }
        $this->save([...$good, WebsiteSettings::WORK_NOT => str_repeat('a', 2001)])->assertJsonValidationErrors(WebsiteSettings::WORK_NOT);
        $this->assertNull(app(WorkArea::class)->label());

        $this->save($good)->assertOk();
        $this->assertSame('tot 60 km van Nunspeet', app(WorkArea::class)->label());
        $this->save([...$good, WebsiteSettings::WORK_KM => ''])->assertOk();
        $this->assertNull(app(WorkArea::class)->label());
    }

    public function test_searches_and_pages_outside_do_not_count_from_the_next_view_on(): void
    {
        $this->connected();
        $site = 'https://aquatechservice.nl';
        $row = static fn (array $keys, int $clicks, int $impressions, float $position): array => ['keys' => $keys, 'clicks' => $clicks, 'impressions' => $impressions, 'position' => $position];
        Http::fake(static fn (Request $request) => Http::response(match ($request['dimensions'] ?? null) {
            ['page', 'query'] => ['rows' => [$row(["{$site}/beregening/zwolle", 'beregening zwolle'], 3, 30, 10), $row(["{$site}/beregening/zwolle", 'beregening maastricht'], 1, 10, 40), $row(["{$site}/contact", 'beregening maastricht'], 1, 10, 40)]],
            ['query'] => ['rows' => [$row(['beregening zwolle'], 3, 30, 10), $row(['beregening maastricht'], 2, 20, 40)]],
            ['page'] => ['rows' => [$row(["{$site}/beregening/zwolle"], 4, 40, 25), $row(["{$site}/beregening/maastricht"], 2, 20, 40), $row(["{$site}/contact"], 1, 10, 40)]],
            default => match (true) {
                $request->url() === 'https://oauth2.googleapis.com/token' => ['access_token' => 'token'],
                str_ends_with($request->url(), '/query') => ['rows' => [$row([], 10, 100, 16)]],
                default => [],
            },
        }));

        $this->getJson(self::FIGURES)->assertOk()->assertJsonPath('report.now.clicks', 10)->assertJsonCount(2, 'report.queries')->assertJsonPath('report.area', null)->assertJsonPath('report.outside', []);

        app(WebsiteSettings::class)->save([WebsiteSettings::WORK_KM => '50']);
        // What Google does not tell by search stays: 100 seen, 20 of them about Maastricht.
        $left = ['clicks' => 8, 'impressions' => 80, 'position' => 10];
        $this->getJson(self::FIGURES)
            ->assertJsonPath('report.now', $left)->assertJsonPath('report.before', $left)
            ->assertJsonCount(1, 'report.queries')->assertJsonPath('report.queries.0.name', 'beregening zwolle')
            ->assertJsonPath('report.pages', [['name' => '/beregening/zwolle', 'clicks' => 3, 'impressions' => 30, 'position' => 20]])
            ->assertJsonPath('report.area', 'tot 50 km van Nunspeet')->assertJsonPath('report.outside', ['beregening maastricht'])->assertJsonMissingPath('report.queriesBefore');
        Http::assertSentCount(8);
    }

    private function connected(): void
    {
        $pair = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($pair);
        openssl_pkey_export($pair, $key);
        self::assertIsString($key);
        app(WebsiteSettings::class)->save([WebsiteSettings::SEARCH_EMAIL => 'website@example.iam.gserviceaccount.com', WebsiteSettings::SEARCH_KEY => $key, WebsiteSettings::SEARCH_SITE => 'sc-domain:aquatechservice.nl']);
    }

    /** @param  array<string, string>  $values
     * @return TestResponse<Response>
     */
    private function save(array $values): TestResponse
    {
        return $this->putJson(self::SETTINGS.'/area', [...$values, 'version' => $this->getJson(self::SETTINGS)->json('area.version')]);
    }
}
