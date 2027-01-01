<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Website\Statistics\ContactClick;
use App\Domains\Website\Statistics\CookieAnswer;
use App\Domains\Website\Statistics\PageView;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\Fluent\AssertableJson;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** The figures of the website that this Hub counts itself (Melding: TAK-0635). Counting is in WebsiteVisitsTest. */
final class WebsiteFiguresTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string FIGURES = 'http://localhost/api/site-figures';

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        // Just after midnight in the Netherlands, still the day before in UTC.
        $this->travelTo('2027-03-09 23:30:00');
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_the_figures_come_from_the_site_itself_until_this_hub_shows_it(): void
    {
        $this->getJson(self::FIGURES)->assertOk()->assertJsonPath('here', true)->assertJsonPath('search', null)->assertJsonCount(4, 'visits.figures');
        config(['website.hosts' => []]);
        $this->getJson(self::FIGURES)->assertOk()->assertJsonPath('here', false)->assertJsonPath('visits', null);
    }

    public function test_the_clicks_to_call_or_send_a_message_have_their_own_bars(): void
    {
        ContactClick::query()->create(['day' => '2027-03-10', 'event' => 'phone', 'times' => 2]);
        $this->figures(7)->where('contact', ['phone' => 2, 'whatsapp' => 0])->where('clicks.since', '10-03-2027')->where('clicks.before', null)
            ->where('clicks.bars', [['from' => '10-03', 'until' => '10-03', 'phone' => 2, 'whatsapp' => 0]]);
    }

    public function test_the_cookie_figures_compare_with_the_period_before_once_that_was_counted(): void
    {
        $this->figures(7)
            ->where('cookies', ['since' => null, 'now' => ['shown' => 0, 'agreed' => 0, 'refused' => 0], 'before' => null, 'bars' => []]);

        $this->answers('2027-03-09', 10, 3, 2);
        $this->answers('2027-03-10', 5, 1, 0);
        $this->figures(7)
            ->where('cookies.since', '09-03-2027')->where('cookies.before', null)
            ->where('cookies.now', ['shown' => 15, 'agreed' => 4, 'refused' => 2])
            ->where('cookies.bars', [
                ['from' => '09-03', 'until' => '09-03', 'shown' => 10, 'agreed' => 3, 'refused' => 2],
                ['from' => '10-03', 'until' => '10-03', 'shown' => 5, 'agreed' => 1, 'refused' => 0],
            ]);

        $this->answers('2027-02-25', 8, 1, 1);
        $this->figures(7)
            ->where('cookies.before', ['shown' => 8, 'agreed' => 1, 'refused' => 1])->has('cookies.bars', 7);
        $this->figures(91)
            ->where('cookies.now.shown', 23)->where('cookies.bars.0.until', '03-03')->has('cookies.bars', 2);
    }

    public function test_the_figures_compare_with_the_period_before(): void
    {
        $this->views('2027-02-01', '/', 'direct', 5);
        $this->views('2027-03-03', '/', 'google', 10);
        $this->views('2027-03-10', '/', 'google', 30);
        $this->views('2027-03-10', '/contact', '', 12);
        $this->views('2027-03-10', '/diensten', 'direct', 10);
        $this->request('2027-03-02 12:00:00');
        // In the Netherlands this is the 10th.
        $this->request('2027-03-09 23:15:00');
        $this->request('2027-03-08 12:00:00', 'google');
        // A mail to the company and an aanvraag of the shop are none of the form of the website.
        $this->request('2027-03-08 12:00:00', kind: Inquiry::MAIL);
        $this->request('2027-03-08 12:00:00', site: Inquiry::SHOP);

        $this->figures(7)
            ->where('from', '04-03-2027')->where('since', '01-02-2027')
            ->where('now', ['requests' => 2, 'visits' => 40, 'views' => 52])
            ->where('before', ['requests' => 1, 'visits' => 10, 'views' => 10])
            ->has('bars', 7)
            ->where('bars.6', ['from' => '10-03', 'until' => '10-03', 'requests' => 1, 'visits' => 40])
            ->where('pages.0', ['path' => '/', 'views' => 30, 'visits' => 30])
            ->where('pages.1', ['path' => '/contact', 'views' => 12, 'visits' => 0])
            ->where('sources', [
                ['label' => 'Google', 'visits' => 30, 'requests' => 1],
                ['label' => 'Rechtstreeks of onbekend', 'visits' => 10, 'requests' => 0],
                ['label' => 'Niet bekend', 'visits' => 0, 'requests' => 1],
            ]);
    }

    public function test_a_page_keeps_the_visits_to_its_old_address(): void
    {
        $this->views('2027-03-09', "/hvtberegening/'t harde", 'google', 8);
        $this->views('2027-03-10', '/beregening/t-harde', 'google', 5);
        $this->views('2027-03-10', '/contact', 'direct', 10);

        $this->figures(7)->where('pages', [
            ['path' => '/beregening/t-harde', 'views' => 13, 'visits' => 13],
            ['path' => '/contact', 'views' => 10, 'visits' => 10],
        ]);
    }

    public function test_a_time_that_was_not_counted_is_unknown(): void
    {
        $this->views('2027-03-09', '/', 'direct', 4);
        // From before the counting, so not in the share of visits.
        $this->request('2027-03-07 12:00:00');
        $this->request('2027-03-09 12:00:00');

        $this->figures(7)
            ->where('now', ['requests' => 2, 'visits' => 4, 'views' => 4])->where('rate', 0.25)
            ->where('before', ['requests' => null, 'visits' => null, 'views' => null])
            ->where('bars.2.requests', null)->where('bars.3.requests', 1)
            ->where('bars.4.visits', null)->where('bars.5.visits', 4)->where('bars.6.visits', 0);
    }

    public function test_the_screen_works_without_any_figures(): void
    {
        $this->figures(28)
            ->where('since', null)->where('now.visits', null)->has('bars', 28);
        $this->figures(364)->has('bars', 13)
            ->where('bars.12.until', '10-03');
    }

    private function figures(int $days): AssertableJson
    {
        $figures = $this->getJson(self::FIGURES)->assertOk()->json("visits.figures.{$days}");
        self::assertIsArray($figures);

        return AssertableJson::fromArray($figures);
    }

    private function answers(string $day, int $shown, int $agreed, int $refused): void
    {
        foreach (['shown' => $shown, 'agreed' => $agreed, 'refused' => $refused] as $event => $times) {
            CookieAnswer::query()->create(['day' => $day, 'event' => $event, 'times' => $times]);
        }
    }

    private function views(string $day, string $path, string $source, int $views): void
    {
        PageView::query()->create(['day' => $day, 'path' => $path, 'source' => $source, 'views' => $views]);
    }

    private function request(string $sentAt, ?string $source = null, string $kind = 'vraag', string $site = Inquiry::SERVICE): void
    {
        (new Inquiry)->forceFill([
            'site' => $site, 'sequence' => ++$this->sequence, 'kind' => $kind, 'name' => 'Jan Jansen', 'email' => 'jan@example.com', 'message' => 'Test',
            'source' => $source, 'status' => Inquiry::NEW, 'created_at' => CarbonImmutable::parse($sentAt),
        ])->save();
    }
}
