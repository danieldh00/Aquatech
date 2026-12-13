<?php

namespace Tests\Feature\Domains\Quotes;

use App\Domains\Quotes\Quote;
use App\Domains\Quotes\QuoteDecisionMail;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakesPdok;
use Tests\TestCase;

/**
 * The mails after a customer's answer on a quote: confirmation to the customer (in the language of the quote) and a
 * notice to the company on acceptance, a notice with the reason on refusal, nothing for staff or without an address.
 */
class QuoteDecisionMailTest extends TestCase
{
    use FakesPdok;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakePdok();
    }

    public function test_acceptance_mails_the_customer_and_the_company(): void
    {
        Mail::fake();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@aquatech.test']);
        [$token, $version] = $this->sharedQuote(['language' => 'en']);

        $this->postJson('/api/public/quote/respond', ['answer' => 'akkoord', 'name' => 'Jan Tuin', 'terms' => true, 'signature' => self::signature(), 'options' => [], 'version' => $version], ['X-Offerte-Token' => $token])->assertOk();

        Mail::assertQueued(QuoteDecisionMail::class, 2);
        Mail::assertQueued(QuoteDecisionMail::class, fn (QuoteDecisionMail $mail): bool => $mail->hasTo('klant@example.com')
            && str_contains($mail->mailSubject, 'approved') && str_contains($mail->text, 'Dear Jan Tuin') && str_contains($mail->text, ' at ') && ! str_contains($mail->text, ' om ') && str_contains($mail->text, '#t='.$token));
        Mail::assertQueued(QuoteDecisionMail::class, fn (QuoteDecisionMail $mail): bool => $mail->hasTo('info@aquatech.test')
            && str_contains($mail->mailSubject, 'geaccordeerd') && str_contains($mail->text, 'Jan Tuin heeft offerte'));
    }

    public function test_refusal_mails_only_the_company_with_the_reason(): void
    {
        Mail::fake();
        app(Settings::class)->set('quoteProfile', ['companyName' => 'AquaTech', 'email' => 'info@aquatech.test']);
        [$token] = $this->sharedQuote();

        $this->postJson('/api/public/quote/respond', ['answer' => 'afgewezen', 'name' => null, 'terms' => false, 'signature' => null, 'options' => [], 'reason' => 'Te duur', 'version' => null], ['X-Offerte-Token' => $token])->assertOk();

        Mail::assertQueued(QuoteDecisionMail::class, 1);
        Mail::assertQueued(QuoteDecisionMail::class, fn (QuoteDecisionMail $mail): bool => $mail->hasTo('info@aquatech.test')
            && str_contains($mail->mailSubject, 'afgewezen') && str_contains($mail->text, 'Reden: Te duur'));
    }

    public function test_no_company_address_skips_that_mail_and_staff_answers_send_nothing(): void
    {
        Mail::fake();
        [$token, $version, $id] = $this->sharedQuote();
        $this->postJson('/api/public/quote/respond', ['answer' => 'akkoord', 'name' => 'Jan Tuin', 'terms' => true, 'signature' => self::signature(), 'options' => [], 'version' => $version], ['X-Offerte-Token' => $token])->assertOk();
        Mail::assertQueued(QuoteDecisionMail::class, 1);
        Mail::assertQueued(QuoteDecisionMail::class, fn (QuoteDecisionMail $mail): bool => $mail->hasTo('klant@example.com'));

        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
        $other = $this->postJson('/api/quotes', $this->draft([]))->assertCreated()->json('id');
        $this->assertIsString($other);
        $this->postJson('/api/quotes/'.$other.'/status', ['status' => 'akkoord'])->assertOk();
        $this->assertNotSame($id, $other);
        Mail::assertNothingQueued();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{0: string, 1: string, 2: string}
     */
    private function sharedQuote(array $extra = []): array
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->postJson('/api/quotes', $this->draft($extra))->assertCreated()->json('id');
        $this->assertIsString($id);
        $url = $this->postJson('/api/quotes/'.$id.'/share')->assertOk()->json('share.url');
        $this->assertIsString($url);
        $token = substr($url, (int) strpos($url, '#t=') + 3);
        $this->app['auth']->forgetGuards();
        $version = $this->getJson('/api/public/quote', ['X-Offerte-Token' => $token])->assertOk()->json('version');
        $this->assertIsString($version);
        $this->assertNotNull(Quote::query()->whereKey($id)->value('id'));

        return [$token, $version, $id];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function draft(array $extra): array
    {
        return [
            'title' => 'Beregening achtertuin',
            'customer' => ['name' => 'Jan Tuin', 'email' => 'klant@example.com', 'address' => "Hoofdstraat 1\n8071 AB Nunspeet"],
            'lines' => [['description' => 'Sproeier', 'quantity' => '2', 'unit' => 'st', 'unit_price_cents' => 1250, 'vat_rate' => 21, 'section' => 'materiaal']],
        ] + $extra;
    }

    private static function signature(): string
    {
        $chunk = static fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0))
            .$chunk('tEXt', 'Comment'."\0".str_repeat('handtekening ', 10))
            .$chunk('IDAT', (string) gzcompress("\0\0\0\0\0")).$chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }
}
