<?php

namespace Tests\Feature\Domains\Klanten;

use App\Domains\Klanten\Customer;
use App\Domains\Webshop\Accounts\AccountMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CustomerLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_routes_need_sign_in_the_right_and_beheer(): void
    {
        $customer = $this->customer();
        $this->postJson('/api/customers/'.$customer->id.'/invite')->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/customers/'.$customer->id.'/invite')->assertForbidden();

        // The right klanten alone does not give a customer an account.
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->postJson('/api/customers/'.$customer->id.'/invite')->assertForbidden();
        $this->postJson('/api/customers/'.$customer->id.'/login/disable')->assertForbidden();
        $this->postJson('/api/customers/'.$customer->id.'/login/enable')->assertForbidden();
        Mail::assertNothingQueued();
    }

    public function test_unknown_customer_gives_404(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = (string) Str::uuid();

        $this->postJson('/api/customers/'.$id.'/invite')->assertNotFound();
        $this->postJson('/api/customers/'.$id.'/login/disable')->assertNotFound();
    }

    public function test_invite_needs_an_email_address_and_a_free_one(): void
    {
        $this->actingAs(User::factory()->admin()->create(['email' => 'beheer@example.com']));

        $this->postJson('/api/customers/'.$this->customer(['email' => null])->id.'/invite')
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/customers/'.$this->customer(['email' => 'beheer@example.com'])->id.'/invite')
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        Mail::assertNothingQueued();
    }

    public function test_invite_makes_a_customer_account_and_mails_the_link(): void
    {
        $customer = $this->customer();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/'.$customer->id.'/invite')->assertOk()
            ->assertJsonPath('customer.login', 'uitgenodigd')
            ->assertJsonStructure(['message']);

        $customer->refresh();
        $this->assertNotNull($customer->user_id);
        $account = User::query()->with('role')->findOrFail($customer->user_id);
        $this->assertSame('jan@example.com', $account->email);
        $this->assertSame('klant', $account->role?->key);
        $this->assertTrue($account->must_change_password);
        Mail::assertQueued(AccountMail::class, fn (AccountMail $mail): bool => $mail->kind === AccountMail::INVITE && $mail->hasTo('jan@example.com'));

        // Sending again reuses the account.
        $this->postJson('/api/customers/'.$customer->id.'/invite')->assertOk();
        $this->assertSame(1, User::query()->where('email', 'jan@example.com')->count());
    }

    public function test_disable_and_enable_the_login(): void
    {
        $account = User::factory()->withRole('klant')->create(['email' => 'jan@example.com']);
        $customer = $this->customer(['user_id' => $account->id]);
        DB::table('sessions')->insert(['id' => 'sessie', 'user_id' => $account->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/'.$this->customer(['name' => 'Zonder', 'email' => 'z@example.com'])->id.'/login/disable')
            ->assertUnprocessable()->assertJsonValidationErrors('customer');

        $this->postJson('/api/customers/'.$customer->id.'/login/disable')->assertOk()->assertJsonPath('customer.login', 'uitgeschakeld');
        $this->assertNotNull($account->refresh()->disabled_at);
        $this->postJson('/api/customers/'.$customer->id.'/invite')->assertUnprocessable()->assertJsonValidationErrors('customer');

        $this->postJson('/api/customers/'.$customer->id.'/login/enable')->assertOk()->assertJsonPath('customer.login', 'actief');
        $this->assertNull($account->refresh()->disabled_at);
    }

    public function test_an_archived_customer_gets_no_sign_in_back(): void
    {
        $account = User::factory()->withRole('klant')->create(['email' => 'jan@example.com', 'disabled_at' => now()]);
        $customer = $this->customer(['user_id' => $account->id, 'archived_at' => now()]);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/customers/'.$customer->id.'/login/enable')
            ->assertUnprocessable()->assertJsonValidationErrors('customer');
        $this->assertNotNull($account->refresh()->disabled_at);
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function customer(array $fields = []): Customer
    {
        $customer = new Customer;
        $customer->forceFill(['name' => 'Jan Jansen', 'email' => 'jan@example.com', ...$fields])->save();

        return $customer;
    }
}
