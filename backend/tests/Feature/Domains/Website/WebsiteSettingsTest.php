<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Settings\Settings;
use App\Domains\Website\Forms\RecipientsChangedMail;
use App\Domains\Website\Forms\Turnstile;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Domains\Website\Transfer\WebsiteImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use PragmaRX\Google2FA\Google2FA;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** The settings of the website in the Hub (Melding: TAK-0635). */
final class WebsiteSettingsTest extends TestCase
{
    use RefreshDatabase, WithWebsite;

    private const string API = 'http://localhost/api/website/settings';

    private const string SITE_KEY = '0x4AAAAAAAsitekey';

    private const string SECRET = '0x4AAAAAAAsecret-of-the-widget';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        $this->actingAs(User::factory()->admin()->create(['name' => 'Beheerder Een']));
    }

    public function test_a_change_shows_on_the_website_and_locks_the_take_over(): void
    {
        $this->get('/over-ons')->assertDontSee('06-12345678');
        $this->assertDatabaseMissing('site_settings', ['name' => WebsiteImport::LOCK]);
        $this->save('company', [WebsiteSettings::PHONE => '06-12345678'])->assertOk()->assertJsonPath('values.'.WebsiteSettings::PHONE, '06-12345678');
        $this->get('/over-ons')->assertSee('06-12345678');
        $this->assertDatabaseHas('site_settings', ['name' => WebsiteImport::LOCK]);
        $this->assertDatabaseHas('audit_log', ['event' => 'website.settings_changed']);
    }

    public function test_two_people_do_not_undo_each_other(): void
    {
        $version = $this->getJson(self::API)->json('measuring.version');
        $this->save('measuring', [WebsiteSettings::CLARITY_ID => 'abcdefghij'])->assertOk();
        $this->save('measuring', [WebsiteSettings::ANALYTICS_ID => '', 'version' => $version])->assertConflict()->assertJsonPath('code', 'changed_elsewhere');
        $this->assertSame('abcdefghij', app(WebsiteSettings::class)->get(WebsiteSettings::CLARITY_ID));
    }

    #[TestWith(['company', WebsiteSettings::PHONE, '12'])]
    #[TestWith(['company', WebsiteSettings::EMAIL, 'geen-adres'])]
    #[TestWith(['company', WebsiteSettings::POSTCODE, '80721'])]
    #[TestWith(['company', WebsiteSettings::KVK, '123'])]
    #[TestWith(['company', WebsiteSettings::INSTAGRAM, 'https://example.com/instagram.com/x'])]
    #[TestWith(['company', WebsiteSettings::FOOTER_PAGES, ''])]
    #[TestWith(['company', WebsiteSettings::FOOTER_PAGES, 'Kapot | /bestaat-niet'])]
    #[TestWith(['company', WebsiteSettings::FOOTER_PAGES, 'Script | javascript:alert(1)'])]
    #[TestWith(['company', WebsiteSettings::FOOTER_PAGES, 'Elders | //example.com'])]
    #[TestWith(['company', WebsiteSettings::FOOTER_PAGES, "Home | /\nNog eens | /"])]
    #[TestWith(['company', WebsiteSettings::FOOTER_DOCUMENTS, 'Voorwaarden | /contact'])]
    #[TestWith(['measuring', WebsiteSettings::ANALYTICS_ID, 'UA-123'])]
    #[TestWith(['measuring', WebsiteSettings::CLARITY_ID, '<script>'])]
    #[TestWith(['measuring', WebsiteSettings::OWN_ADDRESSES, '192.168.1.1'])]
    #[TestWith(['contact', WebsiteSettings::RECIPIENTS, 'een@example.com, geen-adres'])]
    #[TestWith(['contact', WebsiteSettings::SEND_COPY, 'ja'])]
    public function test_what_the_website_cannot_use_is_refused(string $part, string $field, string $value): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::RECIPIENTS => 'een@example.com']);
        $before = app(WebsiteSettings::class)->get($field);
        $this->save($part, [$field => $value])->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertSame($before, app(WebsiteSettings::class)->get($field));
    }

    public function test_every_part_can_be_saved_as_it_came(): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::RECIPIENTS => 'een@example.com']);
        foreach (['contact', 'company', 'measuring'] as $part) {
            $before = $this->getJson(self::API)->assertOk()->json($part);
            $this->save($part, [])->assertOk()->assertExactJson((array) $before);
        }
        Mail::assertNothingQueued();
    }

    public function test_who_gets_the_aanvragen_only_changes_with_the_password_and_a_code(): void
    {
        foreach (['mailGraphTenantId' => 'tuin.example', 'mailGraphClientId' => '0193a1c2-7d4e-7f00-8a00-00000000c009', 'mailGraphSecret' => 'geheim-van-graph', 'mailSender' => 'website@example.nl'] as $name => $value) {
            app(Settings::class)->set($name, $value);
        }
        $settings = app(WebsiteSettings::class);
        $settings->save([WebsiteSettings::RECIPIENTS => 'oud@example.com']);
        $new = [WebsiteSettings::RECIPIENTS => "nieuw@example.com\noud2@example.com"];
        $code = app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP');

        $this->save('contact', $new)->assertJsonValidationErrors('password');
        $this->save('contact', [...$new, 'password' => 'fout', 'code' => $code])->assertJsonValidationErrors('password');
        $this->save('contact', [...$new, 'password' => 'password', 'code' => '000'])->assertJsonValidationErrors('code');
        $this->assertSame(['oud@example.com'], $settings->recipients());
        Mail::assertNothingQueued();

        $this->save('contact', [...$new, 'password' => 'password', 'code' => $code])->assertOk();
        $settings->reload();
        $this->assertSame(['nieuw@example.com', 'oud2@example.com'], $settings->recipients());
        Mail::assertQueued(RecipientsChangedMail::class, static fn (RecipientsChangedMail $mail): bool => $mail->hasTo('oud@example.com')
            && str_contains($mail->render(), 'Beheerder Een') && str_contains($mail->render(), 'nieuw@example.com'));
        // The order or the way to write them is no change.
        $this->save('contact', [WebsiteSettings::RECIPIENTS => 'oud2@example.com, nieuw@example.com'])->assertOk();
    }

    public function test_a_password_cannot_be_guessed_here(): void
    {
        // As in production: there the count of the tries is in the database, where a transaction could undo it.
        config(['cache.default' => 'database']);
        RateLimiter::swap(new \Illuminate\Cache\RateLimiter(Cache::store('database')));
        $new = [WebsiteSettings::RECIPIENTS => 'nieuw@example.com', 'password' => 'fout', 'code' => '000000'];
        foreach (range(1, 5) as $ignored) {
            $this->save('contact', $new)->assertJsonValidationErrors('password');
        }
        $this->save('contact', $new)->assertTooManyRequests();
        // Other changes still go through.
        $this->save('company', [])->assertOk();
    }

    public function test_every_address_needs_its_own_right(): void
    {
        $page = Page::query()->firstOrFail()->id;
        $seo = 'http://localhost/api/website/seo';
        $calls = fn (): array => array_map(static fn (TestResponse $answer): int => $answer->getStatusCode(), [
            $this->getJson(self::API), $this->getJson($seo),
            $this->putJson(self::API.'/contact', []), $this->putJson(self::API.'/turnstile', []), $this->postJson("{$seo}/sitemap/{$page}", []),
            $this->postJson("{$seo}/suggest/paginas/{$page}", ['again' => 'x']), $this->postJson("{$seo}/alt/paginas/{$page}", []),
            $this->deleteJson(self::API.'/turnstile'),
        ]);
        foreach ([
            [[], array_fill(0, 8, 403)],
            [['website.inzien'], [200, 200, ...array_fill(0, 6, 403)]],
            [['website.bewerken'], [200, 200, ...array_fill(0, 5, 422), 200]],
        ] as [$rights, $expected]) {
            $this->actingAs(User::factory()->withRole('installateur')->create(['right_changes' => ['added' => $rights, 'removed' => []]]));
            $this->assertSame($expected, $calls(), implode(',', $rights));
        }
        $this->app->make('auth')->forgetGuards();
        $this->assertSame(array_fill(0, 8, 401), $calls());
    }

    public function test_the_connections_and_the_figures_need_their_own_right(): void
    {
        $page = Page::query()->firstOrFail()->id;
        [$connections, $searches, $figures] = ['http://localhost/api/website/connections', "http://localhost/api/website/searches/paginas/{$page}", 'http://localhost/api/website/figures'];
        $calls = fn (): array => array_map(static fn (TestResponse $answer): int => $answer->getStatusCode(), [
            $this->getJson($connections), $this->getJson($searches),
            $this->putJson("{$connections}/google", []), $this->postJson("{$connections}/google", []), $this->putJson("{$connections}/clarity", []),
            $this->postJson("{$searches}/suggest", ['again' => 'x']), $this->deleteJson("{$connections}/google"), $this->deleteJson("{$connections}/clarity"),
            $this->getJson("{$figures}/google"), $this->getJson("{$figures}/clarity"), $this->postJson("{$figures}/google/index", []),
        ]);
        foreach ([
            [[], array_fill(0, 11, 403)],
            [['website.inzien'], [200, 200, ...array_fill(0, 9, 403)]],
            [['website.bewerken'], [200, 200, ...array_fill(0, 4, 422), 200, 200, ...array_fill(0, 3, 403)]],
            [['rapportages.inzien'], [...array_fill(0, 8, 403), 200, 200, 422]],
        ] as [$rights, $expected]) {
            $this->actingAs(User::factory()->withRole('installateur')->create(['right_changes' => ['added' => $rights, 'removed' => []]]));
            $this->assertSame($expected, $calls(), implode(',', $rights));
        }
        $this->app->make('auth')->forgetGuards();
        $this->assertSame(array_fill(0, 11, 401), $calls());
    }

    public function test_only_a_secret_that_cloudflare_knows_is_saved(): void
    {
        Http::fake([self::verify() => Http::sequence()
            ->push(['success' => false, 'error-codes' => ['invalid-input-secret']])
            ->push('<html>', 503)
            ->push(['success' => false, 'error-codes' => ['invalid-input-response']])]);
        $keys = ['key' => self::SITE_KEY, 'secret' => self::SECRET];
        $this->putJson(self::API.'/turnstile', [])->assertJsonValidationErrors(['key', 'secret']);
        $this->putJson(self::API.'/turnstile', [...$keys, 'key' => '"><script>'])->assertJsonValidationErrors('key');
        $this->putJson(self::API.'/turnstile', $keys)->assertJsonValidationErrors('secret');
        $this->putJson(self::API.'/turnstile', $keys)->assertJsonValidationErrors('secret');
        $this->assertSame('', app(Turnstile::class)->siteKey());

        $this->putJson(self::API.'/turnstile', $keys)->assertOk()->assertJsonPath('site_key', self::SITE_KEY)->assertJsonPath('unproven', true)->assertDontSee(self::SECRET);
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode(DB::table('site_settings')->get()));
        $this->getJson(self::API)->assertOk()->assertDontSee(self::SECRET);

        $this->deleteJson(self::API.'/turnstile')->assertOk()->assertJsonPath('site_key', '')->assertJsonPath('unproven', false);
    }

    public function test_keys_of_two_widgets_do_not_close_the_contact_form(): void
    {
        app(Turnstile::class)->save(self::SITE_KEY, self::SECRET);
        $good = ['success' => true, 'error-codes' => [], 'action' => 'contact', 'hostname' => 'website.test'];
        $bad = ['success' => false, 'error-codes' => ['invalid-input-response']];
        Http::fake([self::verify() => Http::sequence([Http::response($bad), Http::response($good), Http::response($bad)])]);
        $form = ['name' => 'Jan', 'email' => 'jan@example.com', 'phone' => '0612345678', 'message' => 'Een vraag', Turnstile::FIELD => 'token'];

        $passes = fn (): bool => app(Turnstile::class)->passes(request()->create('http://website.test/contact', 'POST', $form));
        $this->assertTrue($passes());
        $this->getJson(self::API)->assertJsonPath('turnstile.unproven', true)->assertJsonPath('turnstile.problem', static fn (mixed $at): bool => is_string($at));
        // From the first good one on the others are refused.
        $this->assertTrue($passes());
        $this->assertFalse($passes());
    }

    public function test_nothing_can_be_saved_before_the_take_over(): void
    {
        Page::query()->forceDelete();
        $this->save('measuring', [])->assertConflict()->assertJsonPath('code', 'no_website');
        $this->putJson(self::API.'/turnstile', ['key' => self::SITE_KEY, 'secret' => self::SECRET])->assertConflict();
        $this->deleteJson(self::API.'/turnstile')->assertConflict();
    }

    private static function verify(): string
    {
        return 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return TestResponse<Response>
     */
    private function save(string $part, array $changes): TestResponse
    {
        $form = $this->getJson(self::API)->json($part);

        return $this->putJson(self::API."/{$part}", [...(array) data_get($form, 'values'), 'version' => data_get($form, 'version'), ...$changes]);
    }
}
