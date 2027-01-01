<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Website\Settings\WebsiteSettings;
use App\Domains\Website\Statistics\ContactClick;
use App\Domains\Website\Statistics\CookieAnswer;
use App\Domains\Website\Statistics\PageView;
use App\Domains\Website\Statistics\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

final class WebsiteVisitsTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const array BROWSER = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/140.0', 'Sec-Fetch-Site' => 'same-origin'];

    protected function setUp(): void
    {
        parent::setUp();
        // Just after midnight in the Netherlands, still the day before in UTC.
        $this->travelTo('2027-03-09 23:30:00');
    }

    public function test_a_visit_and_its_next_pages_are_totals_of_the_day(): void
    {
        $this->post('/bezoek', ['path' => '/', 'from' => 'www.google.com'], self::BROWSER)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        $this->post('/bezoek', ['path' => '/', 'from' => 'www.google.nl'], self::BROWSER);
        $this->post('/bezoek', ['path' => '/Diensten/'], self::BROWSER);
        $this->post('/bezoek', ['path' => '/hvtberegening/zomaar-iets', 'from' => ''], self::BROWSER);

        $this->post('/bezoek', ['path' => '/contact', 'from' => 'www.google.com', 'ad' => '1'], self::BROWSER);

        $this->assertSame([
            ['2027-03-10', '', 'direct', 1],
            ['2027-03-10', '/', 'google', 2],
            ['2027-03-10', '/contact', 'ad', 1],
            ['2027-03-10', '/diensten', '', 1],
        ], $this->counted());
    }

    /** @return array<string, array{array<string, string>}> */
    public static function others(): array
    {
        return [
            'a bot' => [['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']],
            'no browser' => [['User-Agent' => '']],
            'another site' => [['Sec-Fetch-Site' => 'cross-site']],
        ];
    }

    /** @param  array<string, string>  $headers */
    #[DataProvider('others')]
    public function test_what_is_no_visitor_does_not_count(array $headers): void
    {
        $this->post('/bezoek', ['path' => '/', 'from' => ''], [...self::BROWSER, ...$headers])->assertNoContent();
        $this->post('/keuze', ['event' => 'shown'], [...self::BROWSER, ...$headers])->assertNoContent();
        $this->assertSame([], $this->counted());
        $this->assertSame([], $this->cookieAnswers());
    }

    /** @return array<string, array{string, string, bool}> */
    public static function addresses(): array
    {
        return [
            'the address itself' => ["198.51.100.7\n203.0.113.9", '203.0.113.9', false],
            'its neighbour' => ['203.0.113.9', '203.0.113.10', true],
            'in the range' => ['203.0.113.8/29', '203.0.113.15', false],
            'past the range' => ['203.0.113.8/29', '203.0.113.16', true],
            'another device on the same IPv6 network' => ['2001:db8:1:2::5', '2001:db8:1:2:aaaa:bbbb:cccc:dddd', false],
            'another IPv6 network' => ['2001:db8:1:2::5', '2001:db8:1:3::5', true],
            'the IPv6 range of all networks' => ['2001:db8:1::/48', '2001:db8:1:3::5', false],
            'IPv6 while only IPv4 is set' => ['203.0.113.9', '2001:db8:1:2::5', true],
            'nothing set' => ['', '203.0.113.9', true],
        ];
    }

    #[DataProvider('addresses')]
    public function test_own_addresses_do_not_count(string $setting, string $visitor, bool $counts): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::OWN_ADDRESSES => $setting]);
        $this->withServerVariables(['REMOTE_ADDR' => $visitor])
            ->post('/bezoek', ['path' => '/', 'from' => ''], self::BROWSER)->assertNoContent();
        $this->post('/keuze', ['event' => 'agreed'], self::BROWSER)->assertNoContent();
        $this->post('/contactwijze', ['event' => 'phone'], self::BROWSER)->assertNoContent();
        $this->assertCount($counts ? 1 : 0, $this->counted());
        $this->assertSame($counts ? 1 : 0, ContactClick::query()->count());
        $this->assertCount($counts ? 1 : 0, $this->cookieAnswers());
    }

    public function test_one_address_cannot_count_without_end(): void
    {
        for ($i = 0; $i < 65; $i++) {
            $this->post('/bezoek', ['path' => '/', 'from' => ''], self::BROWSER)->assertNoContent();
        }
        $this->assertSame([['2027-03-10', '/', 'direct', 60]], $this->counted());
    }

    public function test_the_answers_to_the_cookie_notice_are_totals_of_the_day(): void
    {
        foreach (['shown', 'shown', 'agreed', 'refused', 'something', ''] as $event) {
            $this->post('/keuze', ['event' => $event], self::BROWSER)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        }
        $this->post('/keuze', ['event' => ['shown']], self::BROWSER)->assertNoContent();
        $this->post('/bezoek', ['path' => ['/'], 'from' => ''], self::BROWSER)->assertNoContent();
        $this->assertSame([], $this->counted());
        $this->assertSame([['2027-03-10', 'agreed', 1], ['2027-03-10', 'refused', 1], ['2027-03-10', 'shown', 2]], $this->cookieAnswers());
    }

    public function test_clicks_on_the_phone_number_and_whatsapp_are_totals_of_the_day(): void
    {
        foreach (['phone', 'phone', 'whatsapp', 'something', ''] as $event) {
            $this->post('/contactwijze', ['event' => $event], self::BROWSER)->assertNoContent()->assertHeaderMissing('Set-Cookie');
        }
        $this->post('/contactwijze', ['event' => ['phone']], self::BROWSER)->assertNoContent();
        $this->post('/contactwijze', ['event' => 'phone'], [...self::BROWSER, 'Sec-Fetch-Site' => 'cross-site'])->assertNoContent();

        $this->assertSame(['phone' => 2, 'whatsapp' => 1], ContactClick::query()->where('day', '2027-03-10')->orderBy('event')->pluck('times', 'event')->all());
    }

    public function test_the_source_of_a_visit(): void
    {
        $hosts = ['', 'www.google.nl', 'com.google.android.googlequicksearchbox', 'gemini.google.com', 'www.bing.com', 'l.facebook.com', 'notgoogle.example', 'netflix.com'];
        $this->assertSame(
            ['direct', 'google', 'google', 'ai', 'search', 'social', 'other', 'other'],
            array_map(static fn (string $host): string => Source::fromHost($host)->value, $hosts),
        );
    }

    /** @return list<array{string, string, string, int}> */
    private function counted(): array
    {
        return array_values(PageView::query()->orderBy('path')->orderBy('source')->get()
            ->map(static fn (PageView $row): array => [$row->day, $row->path, $row->source, $row->views])->all());
    }

    /** @return list<array{string, string, int}> */
    private function cookieAnswers(): array
    {
        return array_values(CookieAnswer::query()->orderBy('event')->get()
            ->map(static fn (CookieAnswer $row): array => [$row->day, $row->event, $row->times])->all());
    }
}
