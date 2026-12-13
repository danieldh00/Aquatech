<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class FirstStartTest extends TestCase
{
    use RefreshDatabase;

    private const CODE = 'start-code-voor-de-test';

    private const PASSWORD = 'een-lang-genoeg-wachtwoord';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        config(['app.setup_code' => self::CODE]);
    }

    /**
     * @param  array<string, string>  $override
     * @return array<string, string>
     */
    private function body(array $override = []): array
    {
        return $override + [
            'code' => self::CODE,
            'name' => 'Daniël',
            'email' => 'Eigenaar@Example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ];
    }

    public function test_status_is_open_with_a_code_and_no_accounts(): void
    {
        $this->getJson('/api/setup')->assertOk()->assertExactJson(['data' => ['open' => true]]);
    }

    public function test_status_is_closed_without_a_configured_code(): void
    {
        config(['app.setup_code' => null]);

        $this->getJson('/api/setup')->assertOk()->assertExactJson(['data' => ['open' => false]]);
        $this->postJson('/api/setup', $this->body())->assertNotFound();
        $this->assertSame(0, User::query()->count());
    }

    public function test_creates_the_owner_with_the_right_code(): void
    {
        $this->postJson('/api/setup', $this->body())->assertCreated();

        $user = User::query()->select(['id', 'name', 'email', 'password', 'role_id', 'disabled_at'])->sole();
        $this->assertSame('eigenaar@example.com', $user->email);
        $this->assertTrue($user->hasRight('beheer'));
        $this->assertTrue(Hash::check(self::PASSWORD, (string) $user->getAuthPassword()));
        $context = AuditEntry::query()->where('event', 'owner.created')->sole()->context;
        $this->assertSame('setup', is_array($context) ? ($context['via'] ?? null) : null);
        $this->getJson('/api/setup')->assertExactJson(['data' => ['open' => false]]);
    }

    public function test_a_wrong_code_creates_nothing_and_is_audited(): void
    {
        $this->postJson('/api/setup', $this->body(['code' => 'verkeerd']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertSame(0, User::query()->count());
        $entry = AuditEntry::query()->where('event', 'owner.setup_refused')->sole();
        $this->assertStringNotContainsString('verkeerd', json_encode($entry->context, JSON_THROW_ON_ERROR));
    }

    public function test_is_closed_once_an_account_exists(): void
    {
        User::factory()->create();

        $this->getJson('/api/setup')->assertExactJson(['data' => ['open' => false]]);
        $this->postJson('/api/setup', $this->body())->assertNotFound();
        $this->assertSame(1, User::query()->count());
    }

    public function test_refuses_a_weak_or_unconfirmed_password(): void
    {
        $this->postJson('/api/setup', $this->body(['password' => 'kort', 'password_confirmation' => 'kort']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson('/api/setup', $this->body(['password_confirmation' => 'iets-anders-helemaal']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertSame(0, User::query()->count());
    }

    public function test_guessing_the_code_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/setup', $this->body(['code' => "fout-{$attempt}"]))->assertUnprocessable();
        }

        $this->postJson('/api/setup', $this->body())->assertStatus(429);
        $this->assertSame(0, User::query()->count());
    }
}
