<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Planner\Plan;
use App\Domains\Settings\Modules;
use App\Domains\Settings\Settings;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Invisible captcha and spam guard of the public forms (ADR 0121): the setting in Beheer (never the secret out), the
 * drawing form with honeypot, fill time, limits and both providers, and the behaviour when the provider is down.
 */
final class CaptchaTest extends TestCase
{
    use RefreshDatabase;

    private const string RECAPTCHA_KEY = '6LcAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

    private const string TURNSTILE_KEY = '0x4AAAAAAAAAAAAAAAAAAAAA';

    private const string SECRET = 'geheime-sleutel-van-de-captcha-0123';

    private const array LAWN = ['id' => 'a1', 'type' => 'lawn', 'name' => 'Gazon', 'pts' => [['x' => 0, 'y' => 0], ['x' => 10, 'y' => 0], ['x' => 10, 'y' => 5]]];

    /** @var list<ClientRequest> */
    private array $calls = [];

    /** @var array<string, mixed>|null what the provider answers now; null = it is down */
    private ?array $current = null;

    private bool $faked = false;

    protected function setUp(): void
    {
        parent::setUp();
        app(Modules::class)->update(['beregening' => true, 'tekening-indienen' => true]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function drawing(array $extra = []): array
    {
        return [
            'name' => 'Test Indiener', 'email' => 'indiener@example.org', 'consent' => true, 'form_ms' => 6000,
            'data' => ['areas' => [self::LAWN]], ...$extra,
        ];
    }

    private function activate(string $provider = CaptchaSettings::RECAPTCHA, string $onUnreachable = 'allow'): void
    {
        app(CaptchaSettings::class)->save([
            'enabled' => true, 'provider' => $provider, 'site_key' => $provider === CaptchaSettings::TURNSTILE ? self::TURNSTILE_KEY : self::RECAPTCHA_KEY,
            'min_score' => 0.5, 'on_unreachable' => $onUnreachable,
        ], self::SECRET);
    }

    /**
     * @param  array<string, mixed>|null  $answer  null = the provider is down
     */
    private function provider(?array $answer): void
    {
        $this->current = $answer;
        if (! $this->faked) {
            $this->faked = true;
            Http::fake(['www.google.com/*' => fn (ClientRequest $request) => $this->answer($request), 'challenges.cloudflare.com/*' => fn (ClientRequest $request) => $this->answer($request)]);
        }
    }

    private function answer(ClientRequest $request): mixed
    {
        $this->calls[] = $request;

        return $this->current === null ? Http::response('Bad gateway', 502) : Http::response($this->current);
    }

    public function test_beheer_only_and_the_secret_never_leaves_the_server(): void
    {
        $this->getJson('/api/admin/captcha')->assertUnauthorized();
        $this->putJson('/api/admin/captcha', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/admin/captcha')->assertForbidden();
        $this->putJson('/api/admin/captcha', [])->assertForbidden();

        $this->provider(['success' => false, 'error-codes' => ['invalid-input-response']]);
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/captcha')->assertOk()->assertJsonPath('captcha.enabled', false)->assertJsonPath('captcha.secret_set', false);
        $body = ['enabled' => true, 'provider' => 'turnstile', 'site_key' => self::TURNSTILE_KEY, 'secret' => self::SECRET, 'min_score' => 0.5, 'on_unreachable' => 'allow'];
        $answer = $this->putJson('/api/admin/captcha', $body)->assertOk()
            ->assertJsonPath('captcha.active', true)->assertJsonPath('captcha.secret_set', true)->assertJsonPath('secret_check', 'ok');
        $this->assertStringNotContainsString(self::SECRET, (string) $answer->getContent());
        $this->assertStringContainsString('challenges.cloudflare.com/turnstile/v0/siteverify', $this->calls[0]->url());
        $audit = AuditEntry::query()->where('event', 'captcha.updated')->sole();
        $this->assertStringNotContainsString(self::SECRET, (string) json_encode($audit->context));
        $stored = (string) json_encode((new Settings)->array(CaptchaSettings::KEY));
        $this->assertStringNotContainsString(self::SECRET, $stored, 'encrypted at rest');

        // Saving again without a secret keeps it; another provider drops it (that secret never works there).
        $this->putJson('/api/admin/captcha', [...$body, 'secret' => null])->assertOk()->assertJsonPath('captcha.secret_set', true);
        $this->putJson('/api/admin/captcha', [...$body, 'provider' => 'recaptcha', 'site_key' => self::RECAPTCHA_KEY, 'secret' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('secret');
    }

    public function test_wrong_input_gives_422(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $base = ['enabled' => false, 'provider' => 'recaptcha', 'site_key' => '', 'min_score' => 0.5, 'on_unreachable' => 'allow'];

        $this->putJson('/api/admin/captcha', [...$base, 'provider' => 'hcaptcha'])->assertUnprocessable()->assertJsonValidationErrors('provider');
        $this->putJson('/api/admin/captcha', [...$base, 'site_key' => self::TURNSTILE_KEY])->assertUnprocessable()->assertJsonValidationErrors('site_key');
        $this->putJson('/api/admin/captcha', [...$base, 'min_score' => 1])->assertUnprocessable()->assertJsonValidationErrors('min_score');
        $this->putJson('/api/admin/captcha', [...$base, 'on_unreachable' => 'misschien'])->assertUnprocessable()->assertJsonValidationErrors('on_unreachable');
        $this->putJson('/api/admin/captcha', [...$base, 'enabled' => true])->assertUnprocessable()->assertJsonValidationErrors(['site_key', 'secret']);
    }

    public function test_without_captcha_the_form_has_no_site_key_and_no_call_is_made(): void
    {
        Http::preventStrayRequests();
        $this->getJson('/api/public/drawing')->assertOk()->assertJsonPath('captcha', null);
        $this->postJson('/api/public/drawing', $this->drawing())->assertCreated();
    }

    public function test_honeypot_fill_time_and_limit_per_address(): void
    {
        $this->postJson('/api/public/drawing', $this->drawing(['website' => 'http://spam.example']))->assertCreated()->assertJson(['reference' => 'ONTVANGEN']);
        $this->postJson('/api/public/drawing', $this->drawing(['form_ms' => 900]))->assertUnprocessable()->assertJson(['error' => 'too_fast']);
        $this->postJson('/api/public/drawing', $this->drawing(['form_ms' => null]))->assertUnprocessable()->assertJson(['error' => 'too_fast']);
        $this->assertSame(0, Plan::query()->count());
        // Same moment possible (frozen clock): compare without order.
        $this->assertEqualsCanonicalizing(['honeypot', 'too_fast', 'too_fast'], AuditEntry::query()->where('event', 'spam_geweigerd')->get()->map(fn (AuditEntry $entry): mixed => $entry->context['reden'] ?? null)->all());

        $this->postJson('/api/public/drawing', $this->drawing())->assertCreated();
        $this->postJson('/api/public/drawing', $this->drawing())->assertCreated();
        // Five attempts per address per hour (the refused ones above count too).
        $this->postJson('/api/public/drawing', $this->drawing())->assertStatus(429)->assertJson(['error' => 'rate_limited']);
        $this->postJson('/api/public/drawing', $this->drawing(['email' => 'ander@example.org']))->assertCreated();
    }

    public function test_recaptcha_checks_token_action_and_score(): void
    {
        $this->activate();
        $this->getJson('/api/public/drawing')->assertJsonPath('captcha', ['siteKey' => self::RECAPTCHA_KEY, 'provider' => 'recaptcha']);

        $this->provider(['success' => true, 'action' => 'drawing_submit', 'score' => 0.9]);
        $this->postJson('/api/public/drawing', $this->drawing())->assertBadRequest()->assertJson(['error' => 'captcha_failed']);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'token-van-google']))->assertCreated();
        $this->assertSame(self::SECRET, $this->calls[0]->data()['secret']);

        $this->provider(['success' => true, 'action' => 'register', 'score' => 0.9]);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'x', 'email' => 'b@example.org']))->assertBadRequest();
        $this->provider(['success' => true, 'action' => 'drawing_submit', 'score' => 0.2]);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'x', 'email' => 'c@example.org']))->assertBadRequest();

        // Three refusals in one test can share a timestamp, so their order is not defined: compare as a set.
        $reasons = AuditEntry::query()->where('event', 'captcha_geweigerd')->get()->map(fn (AuditEntry $entry): mixed => $entry->context['reden'] ?? null)->all();
        $this->assertEqualsCanonicalizing(['missing', 'wrong_action', 'low_score'], $reasons);
        $this->assertStringNotContainsString('token-van-google', (string) json_encode(AuditEntry::query()->pluck('context')->all()));
    }

    public function test_turnstile_passes_with_a_valid_token(): void
    {
        $this->activate(CaptchaSettings::TURNSTILE);
        $this->provider(['success' => true, 'action' => 'drawing_submit']);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'token']))->assertCreated();
        $this->provider(['success' => false, 'error-codes' => ['timeout-or-duplicate']]);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'token', 'email' => 'b@example.org']))->assertBadRequest()->assertJson(['error' => 'captcha_failed']);
    }

    public function test_provider_down_follows_the_setting(): void
    {
        $this->activate(CaptchaSettings::RECAPTCHA, 'allow');
        $this->provider(null);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'x']))->assertCreated();
        $this->assertTrue(AuditEntry::query()->where('event', 'captcha_onbereikbaar')->exists());

        $this->activate(CaptchaSettings::RECAPTCHA, 'block');
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'x', 'email' => 'b@example.org']))->assertStatus(503)->assertJson(['error' => 'captcha_unavailable']);
        // A secret the provider refuses counts as "down" too: not the visitor's fault.
        $this->provider(['success' => false, 'error-codes' => ['invalid-input-secret']]);
        $this->postJson('/api/public/drawing', $this->drawing(['captcha_token' => 'x', 'email' => 'c@example.org']))->assertStatus(503);
    }

    public function test_emergency_switch_turns_the_captcha_off(): void
    {
        $this->activate();
        putenv('CAPTCHA_DISABLED=1');
        try {
            Http::preventStrayRequests();
            $this->getJson('/api/public/drawing')->assertJsonPath('captcha', null);
            $this->postJson('/api/public/drawing', $this->drawing())->assertCreated();
        } finally {
            putenv('CAPTCHA_DISABLED');
        }
    }
}
