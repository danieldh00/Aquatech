<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\PaymentOptions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Beheer > Webshop > Betalen: rights, checks, defaults and saving of the payment options.
 */
final class PaymentOptionsTest extends TestCase
{
    use RefreshDatabase, WebshopOn;

    public function test_the_payment_options_need_beheer_and_are_checked(): void
    {
        $valid = ['online' => true, 'on_account' => 'zakelijk', 'hold_hours' => 48, 'payment_reminder' => false, 'account_hold_days' => 14];

        $this->getJson('/api/webshop/payment')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson('/api/webshop/payment', $valid)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/payment')->assertOk()
            ->assertJsonPath('payment.online', true)->assertJsonPath('payment.on_account', 'iedereen')->assertJsonPath('payment.hold_hours', 24)->assertJsonPath('payment.payment_reminder', true);

        $this->putJson('/api/webshop/payment', ['online' => true, 'on_account' => 'soms', 'hold_hours' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors(['on_account', 'hold_hours']);
        $this->putJson('/api/webshop/payment', [...$valid, 'hold_hours' => 169])->assertUnprocessable()->assertJsonValidationErrors('hold_hours');

        $this->putJson('/api/webshop/payment', $valid)->assertOk()->assertJsonPath('payment.hold_hours', 48)->assertJsonPath('payment.payment_reminder', false);
        $this->getJson('/api/webshop/payment')->assertJsonPath('payment.on_account', 'zakelijk');
        $this->assertSame(48, app(PaymentOptions::class)->holdHours());
        $this->assertDatabaseHas('audit_log', ['event' => 'webshop.payment_options_updated']);
    }
}
