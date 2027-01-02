<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Contact\ContactMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\WebshopOn;
use Tests\Concerns\WithPushPhone;
use Tests\TestCase;

/**
 * The contact page of the shop (ADR 0124, 0191): a message is kept as an aanvraag and goes to the company address with the visitor as reply-to,
 * SpamGuard refuses bots and floods, and nothing the visitor typed ends up in the audit log.
 */
final class ContactTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers, WithPushPhone;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $settings = app(Settings::class);
        $settings->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => 'info@aquatech.example']);
        $settings->set('mailGraphTenantId', 'tuin.example');
        $settings->set('mailGraphClientId', '0193a1c2-7d4e-7f00-8a00-00000000c009');
        $settings->set('mailSender', 'winkel@example.nl');
        $settings->set('mailGraphSecret', 'geheim-van-graph');
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function message(array $extra = []): array
    {
        return [
            'name' => 'Jan Tuin', 'email' => 'Jan@Example.nl', 'phone' => '0612345678', 'order_number' => '',
            'subject' => 'advies', 'message' => "Hoeveel sproeiers heb ik nodig\nvoor 200 m2 gazon?", 'form_ms' => 8000, ...$extra,
        ];
    }

    public function test_a_message_is_mailed_to_the_company_with_the_visitor_as_reply_to(): void
    {
        $this->postJson('/api/shop/contact', $this->message(), $this->shopHeaders())->assertStatus(202)->assertJsonPath('message', __('webshop.contact_sent'));

        Mail::assertQueued(ContactMail::class, function (ContactMail $mail): bool {
            $html = (string) $mail->content()->htmlString;

            return $mail->hasTo('info@aquatech.example') && $mail->hasReplyTo('jan@example.nl')
                && str_contains($html, 'Advies voor een project') && str_contains($html, 'Hoeveel sproeiers heb ik nodig<br>')
                && ! str_contains($html, 'Bestelnummer');
        });
        $this->assertDatabaseHas('inquiries', ['site' => 'aquatechshop', 'sequence' => 1001, 'kind' => 'advies', 'status' => 'nieuw', 'name' => 'Jan Tuin',
            'email' => 'jan@example.nl', 'phone' => '0612345678', 'reference' => '', 'message' => "Hoeveel sproeiers heb ik nodig\nvoor 200 m2 gazon?"]);
        $context = DB::table('audit_log')->where('event', 'webshop.contact_sent')->value('context');
        $this->assertIsString($context);
        $this->assertStringNotContainsString('Jan', $context);
        $this->assertStringNotContainsString('example.nl', $context);
    }

    /** Melding: TAK-0665. */
    public function test_a_message_notifies_the_office_on_the_phone(): void
    {
        $this->giveAPhone(User::factory()->admin()->create());
        Queue::fake([SendWebPush::class]);
        $this->postJson('/api/shop/contact', $this->message(), $this->shopHeaders())->assertStatus(202);
        $this->assertSame(['Nieuwe aanvraag SH-1001'], array_column($this->notifications(), 1));
    }

    public function test_the_text_of_the_visitor_is_escaped_in_the_mail(): void
    {
        $this->postJson('/api/shop/contact', $this->message(['name' => 'Jan <b>Tuin</b>', 'message' => '<script>alert(1)</script> en meer tekst']), $this->shopHeaders())->assertStatus(202);

        Mail::assertQueued(ContactMail::class, function (ContactMail $mail): bool {
            $html = (string) $mail->content()->htmlString;

            return ! str_contains($html, '<script>') && ! str_contains($html, '<b>Tuin') && str_contains($html, '&lt;script&gt;');
        });
    }

    public function test_the_honeypot_answers_as_sent_without_mailing(): void
    {
        $this->postJson('/api/shop/contact', $this->message(['website' => 'https://spam.example']), $this->shopHeaders())->assertStatus(202);

        Mail::assertNothingQueued();
        $this->assertDatabaseCount('inquiries', 0);
        $this->assertTrue(DB::table('audit_log')->where('event', 'spam_geweigerd')->exists());
    }

    public function test_a_form_sent_too_fast_is_refused(): void
    {
        $this->postJson('/api/shop/contact', $this->message(['form_ms' => 400]), $this->shopHeaders())->assertStatus(422)->assertJsonPath('code', 'too_fast');

        Mail::assertNothingQueued();
    }

    public function test_one_address_can_send_three_messages_an_hour(): void
    {
        foreach ([1, 2, 3] as $visitor) {
            $this->postJson('/api/shop/contact', $this->message(), $this->shopHeaders() + ['X-Shop-Visitor' => "bezoeker-{$visitor}"])->assertStatus(202);
        }
        $this->postJson('/api/shop/contact', $this->message(), $this->shopHeaders() + ['X-Shop-Visitor' => 'bezoeker-4'])->assertStatus(429)->assertJsonPath('code', 'rate_limited');

        Mail::assertQueuedCount(3);
    }

    public function test_invalid_fields_are_refused(): void
    {
        $this->postJson('/api/shop/contact', $this->message(['email' => 'geen-adres', 'subject' => 'onbekend', 'message' => 'kort', 'name' => "Jan\nBcc: x@example.nl"]), $this->shopHeaders())
            ->assertStatus(422)->assertJsonValidationErrors(['email', 'subject', 'message', 'name']);

        Mail::assertNothingQueued();
    }

    public function test_control_characters_are_refused(): void
    {
        $this->postJson('/api/shop/contact', $this->message(['name' => "Jan\0Tuin", 'message' => "Hebben jullie\0 druppelslang?"]), $this->shopHeaders())
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'message']);
    }

    public function test_without_a_company_address_the_message_is_still_kept(): void
    {
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech Service', 'email' => '']);

        $this->postJson('/api/shop/contact', $this->message(), $this->shopHeaders())->assertStatus(202);
        Mail::assertNothingQueued();
        $this->assertDatabaseCount('inquiries', 1);
    }
}
