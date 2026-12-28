<?php

namespace Tests\Feature\Domains\Settings;

use App\Domains\Audit\AuditEntry;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\Settings;
use App\Domains\Settings\Spam\CaptchaSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * "Sleutel testen" of the AI key and the captcha secret: a read-only call to the outside service with the stored key.
 */
final class KeyTestTest extends TestCase
{
    use RefreshDatabase;

    /** @var callable(): mixed what the outside service answers now */
    private $answer;

    /** Fakes the outside service once; the answer can change between calls (a second Http::fake() would not replace the first). */
    private function service(callable $answer): void
    {
        $this->answer = $answer;
        Http::fake(fn () => ($this->answer)());
    }

    public function test_guest_gets_401_and_a_user_without_beheer_gets_403(): void
    {
        $this->postJson('/api/admin/settings/test-ai')->assertUnauthorized();
        $this->postJson('/api/admin/captcha/test')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/admin/settings/test-ai')->assertForbidden();
        $this->postJson('/api/admin/captcha/test')->assertForbidden();
    }

    public function test_ai_test_without_a_key_says_so_and_calls_nothing(): void
    {
        Http::fake();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/settings/test-ai')->assertUnprocessable()->assertJsonValidationErrors('anthropicApiKey');

        Http::assertNothingSent();
    }

    public function test_ai_test_asks_for_the_chosen_model_with_the_stored_key(): void
    {
        app(Settings::class)->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        Http::fake(['api.anthropic.com/*' => Http::response(['id' => 'x'])]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/settings/test-ai')->assertOk()->assertJsonPath('model', AiModels::DEFAULT);

        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'GET'
            && str_starts_with($request->url(), 'https://api.anthropic.com/v1/models/')
            && $request->header('x-api-key') === ['sk-ant-test-0000000000000000']);
        $this->assertTrue(AuditEntry::query()->where('event', 'ai.key_tested')->exists());
    }

    public function test_ai_test_uses_the_organisations_own_choice_of_model(): void
    {
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        // An older model that was chosen on purpose stays the choice after the default changed.
        $settings->set('aiModel', 'claude-opus-5-5');
        Http::fake(['api.anthropic.com/*' => Http::response(['id' => 'x'])]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/admin/settings/test-ai')->assertOk()->assertJsonPath('model', 'claude-opus-5-5');

        Http::assertSent(fn (ClientRequest $request): bool => str_ends_with($request->url(), '/claude-opus-5-5'));
    }

    public function test_ai_test_gives_a_readable_answer_per_failure(): void
    {
        app(Settings::class)->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $this->actingAs(User::factory()->admin()->create());

        $this->service(fn () => Http::response([], 401));
        $this->postJson('/api/admin/settings/test-ai')->assertUnprocessable()->assertJsonValidationErrors('anthropicApiKey');

        $this->answer = fn () => Http::response([], 404);
        $this->postJson('/api/admin/settings/test-ai')->assertUnprocessable()->assertJsonValidationErrors('aiModel');

        $this->answer = fn () => Http::response([], 500);
        $this->postJson('/api/admin/settings/test-ai')->assertStatus(503);

        $this->answer = fn () => throw new ConnectionException('down');
        $this->postJson('/api/admin/settings/test-ai')->assertStatus(503);
    }

    public function test_captcha_test_reports_not_set_ok_and_invalid(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->service(fn () => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]));
        $this->postJson('/api/admin/captcha/test')->assertOk()->assertExactJson(['result' => 'not_set']);
        Http::assertNothingSent();

        app(CaptchaSettings::class)->save([
            'enabled' => false, 'provider' => CaptchaSettings::RECAPTCHA, 'site_key' => '', 'min_score' => 0.5, 'on_unreachable' => 'allow',
        ], 'geheime-sleutel-van-de-captcha-0123');

        $this->postJson('/api/admin/captcha/test')->assertExactJson(['result' => 'ok']);

        $this->answer = fn () => Http::response(['success' => false, 'error-codes' => ['invalid-input-secret']]);
        $this->postJson('/api/admin/captcha/test')->assertExactJson(['result' => 'invalid']);
        $this->assertTrue(AuditEntry::query()->where('event', 'captcha.secret_tested')->exists());
    }
}
