<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\InvoiceMail;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Reminders\PaymentReminderSettings;
use App\Domains\Mail\GraphTokenProvider;
use App\Domains\Mail\MailLayout;
use App\Domains\Quotes\DocumentKind;
use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Quotes\QuoteDecisionNotifier;
use App\Domains\Quotes\QuoteMail;
use App\Domains\Quotes\QuoteSettings;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;
use App\Domains\Website\Forms\ConfirmationMail;
use App\Domains\WorkOrders\Mail\AppointmentMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\ConfiguresMail;
use Tests\Support\FakesPdok;
use Tests\Support\PdfText;
use Tests\TestCase;

/** The look and company block per kind of sale on documents, mails and the online quote (ADR 0175, Melding: TAK-0405). */
final class SalesKindBrandTest extends TestCase
{
    use ConfiguresMail;
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
        $this->configureMail();
        (new Settings)->set('appPublicUrl', 'https://app.example.test/');
        (new Settings)->set('quoteProfile', ['companyName' => 'Algemeen BV', 'phone' => '0100000000', 'kvk' => '12345678', 'iban' => 'NL91ABNA0417164300', 'bic' => 'ABNANL2A']);
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_quote_pdf_and_online_quote_carry_the_company_block_of_their_kind(): void
    {
        $this->saveLayout('installatie', ['companyName' => 'Tuinaanleg Test', 'companyPhone' => '0200000000', 'headerStyle' => 'plain', 'logoMode' => 'none', 'headerColor' => '#7a1f1f', 'accentColor' => '#c98a00']);

        foreach (['handel' => ['Aquatech Nederland', '0100000000'], 'installatie' => ['Tuinaanleg Test', '0200000000']] as $kind => [$name, $phone]) {
            $id = $this->quote($kind);
            $text = PdfText::of((string) $this->get('/api/quotes/'.$id.'/pdf')->assertOk()->getContent());
            $this->assertStringContainsString($name, $text);
            $this->assertStringContainsString($phone, $text);
            // The registration number belongs to the company behind both names.
            $this->assertStringContainsString('12345678', $text);

            $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
            $this->assertIsString($url);
            $company = $this->getJson('/api/public/quote', ['X-Offerte-Token' => substr($url, (int) strpos($url, '#t=') + 3)])->assertOk()
                ->assertJsonPath('company.name', $name)->assertJsonPath('company.logo_band', $kind === 'handel')
                ->assertJsonPath('company.header_color', $kind === 'handel' ? null : '#7a1f1f')->assertJsonPath('company.accent_color', $kind === 'handel' ? null : '#c98a00')->json('company.logo_url');
            if ($kind === 'handel') {
                $this->assertIsString($company);
                $this->get($company)->assertOk()->assertHeader('Content-Type', 'image/png');
            } else {
                $this->assertNull($company);
            }
        }
    }

    public function test_an_iban_of_its_own_drops_the_bic_of_the_general_account(): void
    {
        $this->saveLayout('installatie', ['companyIban' => 'NL02RABO0123456789']);
        $settings = app(InvoiceSettings::class);

        $this->assertSame(['NL02RABO0123456789', ''], [$settings->profile('installatie')['iban'], $settings->profile('installatie')['bic']]);
        $this->assertSame(['NL91ABNA0417164300', 'ABNANL2A'], [$settings->profile('handel')['iban'], $settings->profile('handel')['bic']]);
        $this->assertSame('Algemeen BV', $settings->profile()['company_name'], 'no kind: the general details');
    }

    public function test_invoice_credit_note_and_mails_follow_the_quote(): void
    {
        Mail::fake();
        $this->saveLayout('installatie', ['companyName' => 'Tuinaanleg Test', 'companyEmail' => 'aanleg@example.com']);
        $id = $this->quote('installatie');
        $this->postJson('/api/quotes/'.$id.'/send', ['to' => 'klant@example.com'])->assertOk();
        Mail::assertQueued(QuoteMail::class, fn (QuoteMail $mail): bool => $mail->salesKind === 'installatie' && str_contains($mail->text, 'Tuinaanleg Test'));

        $this->postJson('/api/quotes/'.$id.'/status', ['status' => 'akkoord'])->assertOk();
        $invoiceId = $this->postJson('/api/quotes/'.$id.'/invoice')->assertSuccessful()->json('invoice_id');
        $this->assertIsString($invoiceId);
        $this->postJson('/api/invoices/'.$invoiceId.'/finalize')->assertOk();
        $this->postJson('/api/invoices/'.$invoiceId.'/send', ['to' => 'klant@example.com'])->assertOk();
        Mail::assertQueued(InvoiceMail::class, fn (InvoiceMail $mail): bool => $mail->salesKind === 'installatie' && str_contains($mail->text, 'Tuinaanleg Test'));
        $this->assertStringContainsString('Tuinaanleg Test', PdfText::of((string) $this->get('/api/invoices/'.$invoiceId.'/pdf')->assertOk()->getContent()));

        $this->postJson('/api/invoices/'.$invoiceId.'/credit')->assertSuccessful();
        $credit = Invoice::query()->select(Invoice::COLUMNS)->where('credit_of_id', $invoiceId)->sole();
        $this->assertSame('installatie', DocumentKind::ofInvoice($credit));
    }

    public function test_the_appointment_of_a_work_order_without_quote_is_installatie(): void
    {
        Mail::fake();
        $this->saveLayout('installatie', ['companyName' => 'Tuinaanleg Test', 'companyEmail' => 'aanleg@example.com']);
        $id = $this->postJson('/api/workorders', ['title' => 'Onderhoud', 'planned_date' => now()->addWeek()->toDateString(), 'customer' => ['name' => 'Test Klant', 'email' => 'klant@example.com']])->assertCreated()->json('id');
        $this->assertIsString($id);

        $this->putJson('/api/admin/mail-templates/appointment_nl', ['subject' => 'Tot snel ({nummer}), {bedrijf}', 'body' => "Dag {klant},\n\nWij komen op {moment}."])->assertOk();
        $this->assertStringStartsWith('Tot snel (WO-', $this->subject('/api/workorders/'.$id.'/appointment-mail'));
        $this->deleteJson('/api/admin/mail-templates/appointment_nl')->assertOk();
        $this->postJson('/api/workorders/'.$id.'/send', ['to' => 'klant@example.com'])->assertSuccessful();
        Mail::assertQueued(AppointmentMail::class, fn (AppointmentMail $mail): bool => $mail->salesKind === 'installatie'
            && $mail->replyToAddress === 'aanleg@example.com' && $mail->mailSubject === 'Uw afspraak met Tuinaanleg Test');
    }

    public function test_a_graph_mail_leaves_in_the_look_of_its_kind_without_the_header(): void
    {
        config(['mail.default' => 'graph']);
        $this->app->forgetInstance(GraphTokenProvider::class);
        (new MailLayout(new Settings))->save(['headerStyle' => 'band', 'headerColor' => '#102040']);
        $this->saveLayout('installatie', ['companyName' => 'Tuinaanleg Test', 'headerColor' => '#0a5a2a']);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);
        foreach (['handel', 'installatie'] as $kind) {
            Mail::to('klant@example.com')->send((new QuoteMail($this->quote($kind), 'Offerte', 'Hallo'))->forKind($kind));
        }

        $bodies = [];
        foreach (Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'sendMail')) as [$request]) {
            $bodies[] = data_get($request->data(), 'message.body.content');
            $this->assertStringNotContainsString('X-Aquatech-Soort', $request->body());
        }
        $this->assertCount(2, $bodies);
        $this->assertIsString($bodies[0]);
        $this->assertIsString($bodies[1]);
        $this->assertStringContainsString('bgcolor="#102040"', $bodies[0]);
        $this->assertStringContainsString('Aquatech Nederland', $bodies[0]);
        $this->assertStringContainsString('bgcolor="#0a5a2a"', $bodies[1]);
        $this->assertStringContainsString('Tuinaanleg Test', $bodies[1]);
    }

    /** Melding: TAK-0697. */
    public function test_the_confirmation_of_the_website_leaves_in_the_look_of_that_website(): void
    {
        config(['mail.default' => 'graph', 'website.hosts' => ['aquatechservice.nl']]);
        $this->app->forgetInstance(GraphTokenProvider::class);
        $this->saveLayout('installatie', ['companyName' => 'Tuinaanleg Test', 'companyWebsite' => 'iets-anders.example']);
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);
        Mail::to('klant@example.com')->send(new ConfirmationMail('Uw bericht', 'Dank u wel.', null));

        [[$request]] = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'sendMail'))->values()->all();
        $html = data_get($request->data(), 'message.body.content');
        $this->assertIsString($html);
        $this->assertStringContainsString('<img src="https://aquatechservice.nl/storage/mail-logo/', $html);
        $this->assertStringContainsString('Tuinaanleg Test', $html);
        $this->assertStringContainsString('aquatechservice.nl</td>', $html);
        $this->assertStringNotContainsString('X-Aquatech-Site', $request->body());
    }

    public function test_the_mail_texts_follow_the_kind_and_an_empty_installatie_text_is_that_of_handel(): void
    {
        $settings = (array) $this->getJson('/api/quotes/settings')->assertOk()->json();
        $this->assertSame('', $settings['mail_subject'], 'nothing of its own yet');
        $this->putJson('/api/quotes/settings', [...$settings, 'trade_mail_subject' => 'Handel {nummer}'])->assertOk();
        $trade = $this->quote('handel');
        $installation = $this->quote('installatie');
        $this->assertStringStartsWith('Handel ', $this->subject('/api/quotes/'.$trade.'/mail'));
        $this->assertStringStartsWith('Handel ', $this->subject('/api/quotes/'.$installation.'/mail'));
        $this->putJson('/api/quotes/settings', [...$settings, 'trade_mail_subject' => 'Handel {nummer}', 'mail_subject' => 'Aanleg {nummer}'])->assertOk();
        $this->assertStringStartsWith('Handel ', $this->subject('/api/quotes/'.$trade.'/mail'));
        $this->assertStringStartsWith('Aanleg ', $this->subject('/api/quotes/'.$installation.'/mail'));

        // An emptied Handel text is the standard text again; the own text of Installatie stays.
        $this->putJson('/api/quotes/settings', [...$settings, 'trade_mail_subject' => '', 'mail_subject' => 'Aanleg {nummer}', 'terms_line' => ''])->assertOk()
            ->assertJsonPath('trade_mail_subject', QuoteSettings::DEFAULT_SUBJECT)->assertJsonPath('mail_subject', 'Aanleg {nummer}')
            // The line about the terms can be switched off.
            ->assertJsonPath('terms_line', '')->assertJsonPath('trade_terms_line', QuoteSettings::DEFAULT_TERMS_LINE);
        $this->assertStringStartsWith('Aanleg ', $this->subject('/api/quotes/'.$installation.'/mail'));

        $current = (array) $this->getJson('/api/invoices/settings')->assertOk()->assertJsonPath('settings.installation_mail_subject', '')->json();
        $this->assertIsArray($current['settings']);
        $this->putJson('/api/invoices/settings', ['settings' => [...$current['settings'], 'installation_mail_subject' => 'Aanlegfactuur {nummer}'], 'profile' => $current['profile']])->assertOk()
            ->assertJsonPath('settings.installation_mail_subject', 'Aanlegfactuur {nummer}');
        $this->assertStringStartsWith('Aanlegfactuur', $this->subject('/api/invoices/'.$this->invoice($installation).'/mail'));
        $this->assertStringStartsWith('Factuur', $this->subject('/api/invoices/'.$this->invoice($trade).'/mail'));

        $reminders = PaymentReminderSettings::clean(['steps' => [['key' => 'herinnering', 'enabled' => true, 'days' => 7, 'installation_subject' => 'Aanleg: {nummer} staat open']]])['steps'][0];
        $this->assertSame('Aanleg: {nummer} staat open', PaymentReminderSettings::mail($reminders, 'installatie')['subject']);
        $this->assertSame($reminders['text'], PaymentReminderSettings::mail($reminders, 'installatie')['text']);
        $this->assertSame($reminders['subject'], PaymentReminderSettings::mail($reminders, 'handel')['subject']);
    }

    public function test_the_confirmation_after_acceptance_uses_the_own_text_of_its_kind(): void
    {
        Mail::fake();
        $this->putJson('/api/admin/mail-templates/quote_accepted_installatie', ['subject' => 'Top: {nummer}', 'body' => "Dag {klant},\n\nWij plannen {nummer} in.\n\n{link}\n\n{bedrijf}"])->assertOk();
        foreach (['handel' => 'Bevestiging: offerte ', 'installatie' => 'Top: '] as $kind => $subject) {
            $id = $this->quote($kind);
            $this->postJson('/api/quotes/'.$id.'/share')->assertOk();
            Quote::query()->whereKey($id)->update(['acceptance' => ['name' => 'Test Klant', 'at' => '2026-12-01T09:00:00Z']]);
            app(QuoteDecisionNotifier::class)->accepted($id);
            Mail::assertQueued(QuoteDecisionMail::class, fn (QuoteDecisionMail $mail): bool => $mail->hasTo('klant@example.com') && $mail->salesKind === $kind && str_starts_with($mail->mailSubject, $subject)
                && str_contains($mail->text, $kind === 'handel' ? 'op 1 december 2026 om 10:00, voor € 30,25 incl. btw.' : 'AquaTechService'));
        }
    }

    private function subject(string $url): string
    {
        $subject = $this->getJson($url)->assertOk()->json('subject');
        $this->assertIsString($subject);

        return $subject;
    }

    private function invoice(string $quoteId): string
    {
        $this->postJson('/api/quotes/'.$quoteId.'/status', ['status' => 'akkoord'])->assertOk();
        $id = $this->postJson('/api/quotes/'.$quoteId.'/invoice')->assertSuccessful()->json('invoice_id');
        $this->assertIsString($id);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $change
     */
    private function saveLayout(string $kind, array $change): void
    {
        $this->putJson('/api/admin/document-layout?kind='.$kind, [...DocumentLayout::DEFAULTS, ...$change])->assertOk();
    }

    private function quote(string $kind): string
    {
        $id = $this->postJson('/api/quotes', [
            'kind' => 'installatie', 'title' => 'Beregening', 'customer' => ['name' => 'Test Klant', 'email' => 'klant@example.com'],
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);
        // An own line needs Installatie; the kind itself is what these tests are about.
        Quote::query()->whereKey($id)->update(['kind' => $kind]);

        return $id;
    }
}
