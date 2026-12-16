<?php

namespace Tests\Feature\Domains\Auth;

use App\Domains\Auth\LoginDelay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Sign-in hardening of the old app (Melding: TAK-0066): a rising delay after repeated failures, an IPv6 visitor counted
 * per /64 network, and a user who must change the password can only do that.
 */
final class LoginHardeningTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return TestResponse<Response>
     */
    private function failedLogin(string $email = 'eigenaar@example.com', string $ip = '203.0.113.9'): TestResponse
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->postJson('/api/auth/login', ['email' => $email, 'password' => 'fout']);
    }

    public function test_visitor_is_the_ipv4_address_or_the_ipv6_64_network(): void
    {
        $this->assertSame('203.0.113.9', LoginDelay::visitor('203.0.113.9'));
        $this->assertSame('20010db800010002::/64', LoginDelay::visitor('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame(LoginDelay::visitor('2001:db8:1:2::1'), LoginDelay::visitor('2001:db8:1:2:ffff::2'));
        $this->assertNotSame(LoginDelay::visitor('2001:db8:1:2::1'), LoginDelay::visitor('2001:db8:1:3::1'));
    }

    public function test_repeated_failures_make_the_wait_longer_each_time(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);
        $this->travelTo(now()->startOfMinute());

        for ($i = 0; $i < 5; $i++) {
            $this->failedLogin()->assertUnprocessable();
        }
        // Five free failures, then the limiter per minute; after a minute the sixth one still goes through and starts the delay.
        $this->travel(61)->seconds();
        $this->failedLogin()->assertUnprocessable();
        $this->failedLogin()->assertTooManyRequests()->assertJsonPath('code', 'login_delayed')->assertJsonPath('retry_after', 60)->assertHeader('Retry-After', '60');
        // The correct password is refused too while the delay runs.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'password'])
            ->assertTooManyRequests()->assertJsonPath('code', 'login_delayed');

        $this->travel(61)->seconds();
        $this->failedLogin()->assertUnprocessable();
        // The next wait is twice as long.
        $this->failedLogin()->assertTooManyRequests()->assertJsonPath('retry_after', 120);
    }

    public function test_an_ipv6_visitor_cannot_change_address_inside_its_64_network(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);
        $this->travelTo(now()->startOfMinute());
        for ($i = 0; $i < 5; $i++) {
            $this->failedLogin('eigenaar@example.com', '2001:db8:1:2::'.($i + 1))->assertUnprocessable();
        }
        $this->travel(61)->seconds();
        $this->failedLogin('eigenaar@example.com', '2001:db8:1:2:aaaa::1')->assertUnprocessable();

        $this->failedLogin('eigenaar@example.com', '2001:db8:1:2:bbbb::7')->assertTooManyRequests()->assertJsonPath('code', 'login_delayed');
        // Another network and another account are not slowed down.
        $this->failedLogin('eigenaar@example.com', '2001:db8:1:3::1')->assertUnprocessable();
        $this->failedLogin('ander@example.com', '2001:db8:1:2:bbbb::7')->assertUnprocessable();
    }

    public function test_a_correct_sign_in_clears_the_count_of_the_account(): void
    {
        User::factory()->create(['email' => 'eigenaar@example.com']);
        for ($i = 0; $i < 3; $i++) {
            $this->failedLogin()->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/api/auth/login', ['email' => 'eigenaar@example.com', 'password' => 'password'])->assertOk();
        $this->assertNull(Cache::get('login-delay:account:'.hash('sha256', 'eigenaar@example.com|203.0.113.9')));
    }

    public function test_a_user_who_must_change_the_password_can_only_do_that(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
        $user = User::factory()->withRole('installateur')->create(['must_change_password' => true]);
        $this->actingAs($user);

        $this->getJson('/api/me')->assertOk()->assertJsonPath('must_change_password', true);
        $this->getJson('/api/customers')->assertForbidden()->assertJsonPath('code', 'password_change_required');

        $new = 'een-lang-nieuw-wachtwoord';
        $this->putJson('/api/auth/user/password', ['current_password' => 'password', 'password' => $new, 'password_confirmation' => $new])->assertOk();

        $this->assertFalse((bool) $user->fresh()?->must_change_password);
        $this->getJson('/api/me')->assertOk()->assertJsonPath('must_change_password', false);
        $this->getJson('/api/customers')->assertOk();
    }
}
