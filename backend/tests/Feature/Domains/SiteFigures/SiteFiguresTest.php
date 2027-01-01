<?php

namespace Tests\Feature\Domains\SiteFigures;

use App\Domains\Inquiries\Sites\RequireServiceToken;
use App\Domains\Inquiries\Sites\ServiceToken;
use App\Domains\Inquiries\Sites\ShopToken;
use App\Domains\SiteFigures\SiteFigure;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The figures of the website Aquatechservice (ADR 0195, Melding: TAK-0628). */
final class SiteFiguresTest extends TestCase
{
    use RefreshDatabase;

    private const string SEND = '/api/site-figures/aquatechservice';

    protected function setUp(): void
    {
        parent::setUp();
        $this->forget();
    }

    protected function tearDown(): void
    {
        $this->forget();
        parent::tearDown();
    }

    /** The hash and the limits are in the file cache, which outlives a test. */
    private function forget(): void
    {
        Cache::store('file')->forget(ServiceToken::CACHE_KEY);
        Cache::store('file')->forget(ShopToken::CACHE_KEY);
        foreach ([true, false] as $valid) {
            RequireServiceToken::limiter()->clear(RequireServiceToken::key('127.0.0.1', $valid));
        }
    }

    /** @return array<string, mixed> */
    private static function figures(int $visits = 40): array
    {
        $period = [
            'from' => '04-12-2026', 'until' => '31-12-2026', 'since' => '29-12-2026', 'now' => ['requests' => 3, 'visits' => $visits, 'views' => 90],
            'before' => ['requests' => 1, 'visits' => null, 'views' => null], 'bars' => [['from' => '04-12', 'until' => '04-12', 'requests' => 0, 'visits' => null]],
            'pages' => [['path' => '/beregening/nunspeet', 'views' => 12, 'visits' => 8]], 'sources' => [['label' => 'Google', 'visits' => 30, 'requests' => 2]], 'contact' => ['phone' => 4, 'whatsapp' => 1],
        ];
        $found = ['clicks' => 5, 'impressions' => 200, 'position' => 8.4];

        return [
            'visits' => [7 => $period, 28 => $period, 91 => $period, 364 => $period],
            'search' => ['from' => '01-12-2026', 'until' => '28-12-2026', 'now' => $found, 'before' => $found, 'queries' => [['name' => 'beregening nunspeet', ...$found]], 'pages' => [['name' => '/beregening/nunspeet', ...$found]]],
        ];
    }

    public function test_only_the_token_of_the_site_sends_and_only_a_role_with_reports_reads(): void
    {
        $this->putJson(self::SEND, self::figures())->assertUnauthorized();
        $this->withToken(app(ShopToken::class)->generate())->putJson(self::SEND, self::figures())->assertUnauthorized();
        $token = app(ServiceToken::class)->generate();
        $this->withToken($token)->putJson(self::SEND, self::figures())->assertOk();
        // The token cannot read.
        $this->withToken($token)->getJson('/api/site-figures')->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('klanten.inzien')->create())->getJson('/api/site-figures')->assertForbidden();
        $this->actingAs(User::factory()->withRights('rapportages.inzien')->create())->getJson('/api/site-figures')->assertOk()
            ->assertJsonPath('visits.figures.28.now.visits', 40)->assertJsonPath('search.figures.queries.0.name', 'beregening nunspeet');
    }

    public function test_new_figures_replace_the_old_and_those_of_google_stay_when_they_are_missing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/site-figures')->assertOk()->assertExactJson(['here' => false, 'visits' => null, 'search' => null]);
        $token = app(ServiceToken::class)->generate();
        $this->withToken($token)->putJson(self::SEND, self::figures())->assertOk();
        $this->travel(1)->hours();
        $this->withToken($token)->putJson(self::SEND, ['search' => null] + self::figures(41))->assertOk();

        $this->assertSame(2, SiteFigure::query()->count());
        $answer = $this->getJson('/api/site-figures')->assertJsonPath('visits.figures.7.now.visits', 41)->assertJsonPath('search.figures.now.clicks', 5);
        $this->assertNotSame($answer->json('visits.sent_at'), $answer->json('search.sent_at'));
    }

    /** @return array<string, array{string, mixed}> */
    public static function wrong(): array
    {
        return [
            'an address of another site' => ['visits.28.pages.0.path', '//kwaad.example'],
            'a script as address' => ['visits.28.pages.0.path', 'javascript:alert(1)'],
            'a negative number' => ['visits.7.now.visits', -1],
            'a missing period' => ['visits.364', null],
            'too many searches' => ['search.queries', array_fill(0, 51, ['name' => 'a', 'clicks' => 1, 'impressions' => 1, 'position' => 1])],
            'a field that is not known' => ['visits.7.extra', 'x'],
            'a number that is left out' => ['visits.7.now', ['requests' => 3, 'visits' => 1]],
            'a comparison that is left out' => ['visits.7.before', ['requests' => 3]],
            'a bar without its visits' => ['visits.7.bars', [['from' => '04-12', 'until' => '04-12', 'requests' => 0]]],
            'a number as text' => ['visits.7.now.visits', '12'],
            'a position as text' => ['search.now.position', '8.4'],
            'a position in words' => ['search.now.position', 'hoog'],
        ];
    }

    #[DataProvider('wrong')]
    public function test_it_refuses_what_it_does_not_know(string $field, mixed $value): void
    {
        $figures = self::figures();
        Arr::set($figures, $field, $value);
        $this->withToken(app(ServiceToken::class)->generate())->putJson(self::SEND, $figures)->assertUnprocessable();
        $this->assertSame(0, SiteFigure::query()->count());
    }

    public function test_a_period_without_a_comparison_is_kept(): void
    {
        $figures = self::figures();
        Arr::set($figures, 'visits.7.before', null);
        $this->withToken(app(ServiceToken::class)->generate())->putJson(self::SEND, $figures)->assertOk();
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/site-figures')->assertOk()->assertJsonPath('visits.figures.7.before', null);
    }

    public function test_another_company_sees_none_of_it(): void
    {
        $this->withToken(app(ServiceToken::class)->generate())->putJson(self::SEND, self::figures())->assertOk();
        DB::table('site_figures')->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->actingAs(User::factory()->admin()->create())->getJson('/api/site-figures')->assertOk()->assertExactJson(['here' => false, 'visits' => null, 'search' => null]);
    }
}
