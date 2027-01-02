<?php

namespace Tests\Feature\Domains\Website;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPhoto;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Settings\Settings;
use App\Domains\Website\Forms\ConfirmationMail;
use App\Domains\Website\Forms\ContactMail;
use App\Domains\Website\Forms\Turnstile;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Settings\WebsiteSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\Concerns\WithPushPhone;
use Tests\Concerns\WithWebsite;
use Tests\TestCase;

/** The contact form of the website: what it keeps in Aanvragen, what it mails and what it refuses. */
final class WebsiteContactTest extends TestCase
{
    use RefreshDatabase, WithPushPhone, WithWebsite;

    private const string ADDRESS = '/contact/vraag/indienen';

    private const array FORM = [
        'first_name' => 'Test', 'last_name' => 'Bezoeker', 'email' => 'Bezoeker@example.com', 'phone' => '', 'address' => '',
        'message' => "Eerste regel\n<b>tweede</b>", 'my_name' => '',
    ];

    private const string VERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private const string SECRET = '0x4AAAAAAAsecret-of-the-widget';

    private const array GOOD = ['success' => true, 'error-codes' => [], 'action' => 'contact', 'hostname' => 'website.test'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        Http::preventStrayRequests();
        foreach (['mailGraphTenantId' => 'tuin.example', 'mailGraphClientId' => '0193a1c2-7d4e-7f00-8a00-00000000c009', 'mailSender' => 'website@example.nl', 'mailGraphSecret' => 'geheim-van-graph'] as $name => $value) {
            app(Settings::class)->set($name, $value);
        }
    }

    public function test_without_mail_the_aanvraag_is_kept(): void
    {
        Mail::fake();
        app(Settings::class)->set('mailGraphSecret', '');
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        Mail::assertNothingQueued();
        $this->assertSame(1, Inquiry::query()->count());
    }

    /** Melding: TAK-0665. */
    public function test_a_form_notifies_the_office_on_the_phone(): void
    {
        Mail::fake();
        $this->giveAPhone(User::factory()->admin()->create());
        Queue::fake([SendWebPush::class]);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $this->assertSame(['Nieuwe aanvraag AS-1001'], array_column($this->notifications(), 1));
    }

    public function test_a_form_becomes_an_aanvraag_and_is_mailed_to_the_company_and_the_visitor(): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::RECIPIENTS => 'een@example.com, twee@example.com, geen-adres']);
        /** @var list<Email> $mails */
        $mails = [];
        Event::listen(static function (MessageSent $event) use (&$mails): void {
            $mails[] = $event->message;
        });
        $sent = $this->postJson(self::ADDRESS, [...self::FORM, 'phone' => '06 12345678', 'photo' => $this->photo()]);
        $sent->assertOk()->assertExactJson(['redirect' => '/'.DatabasePages::THANKS])->assertCookieMissing('laravel_session');

        $inquiry = Inquiry::query()->sole();
        $this->assertSame([Inquiry::SERVICE, 'aanvraag', 'Test Bezoeker', 'bezoeker@example.com', '06 12345678', self::FORM['message'], Inquiry::NEW, 'AS-1001'],
            [$inquiry->site, $inquiry->kind, $inquiry->name, $inquiry->email, $inquiry->phone, $inquiry->message, $inquiry->status, $inquiry->number()]);
        $this->assertSame($this->png(), $inquiry->photo?->bytes());

        $this->assertCount(2, $mails);
        [$company, $visitor] = $mails;
        $this->assertSame(['een@example.com', 'twee@example.com'], $this->addresses($company->getTo()));
        $this->assertSame(['bezoeker@example.com'], $this->addresses($company->getReplyTo()));
        $this->assertSame('foto.png', $company->getAttachments()[0]->getFilename());
        $html = (string) $company->getHtmlBody();
        $this->assertStringContainsString('&lt;b&gt;tweede&lt;/b&gt;', $html);
        // An answer of the company quotes this mail to the visitor.
        $this->assertStringNotContainsString('AS-1001', $html);
        $this->assertStringNotContainsString('/app/', $html);

        $this->assertSame(['bezoeker@example.com'], $this->addresses($visitor->getTo()));
        $this->assertSame(['een@example.com'], $this->addresses($visitor->getReplyTo()));
        // Anyone can fill in that address, so the mail has nothing of the form.
        $this->assertStringContainsString('Bedankt voor uw aanvraag.', (string) $visitor->getHtmlBody());
        foreach (['Bezoeker', 'bezoeker@example.com', 'regel', 'tweede', '12345678'] as $typed) {
            $this->assertStringNotContainsString($typed, $visitor->getHtmlBody().$visitor->getSubject());
        }
    }

    public function test_the_queue_has_nothing_of_the_visitor_in_plain_text(): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::RECIPIENTS => 'een@example.com']);
        config(['queue.default' => 'database']);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $jobs = $this->app->make('db')->table('jobs')->pluck('payload')->implode("\n");
        $this->assertStringContainsString('ContactMail', $jobs);
        foreach (['bezoeker@example.com', 'Bezoeker', 'tweede'] as $typed) {
            $this->assertStringNotContainsString($typed, $jobs);
        }
    }

    public function test_a_photo_that_is_too_large_to_mail_is_named_in_the_mail(): void
    {
        $this->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertOk();
        InquiryPhoto::query()->update(['size_bytes' => 9_000_000]);
        $mail = new ContactMail(Inquiry::query()->sole()->id, 'Nieuwe aanvraag');
        $mail->assertSeeInHtml('te groot om mee te sturen');
        $this->assertSame([], $mail->attachments());
    }

    public function test_there_is_a_limit_on_the_confirmations_of_an_hour(): void
    {
        Mail::fake();
        for ($i = 1; $i <= 62; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->postJson(self::ADDRESS, self::FORM)->assertOk();
        }
        Mail::assertQueued(ConfirmationMail::class, 60);
        $this->assertSame(62, Inquiry::query()->count());
    }

    public function test_without_a_text_or_recipients_nothing_is_mailed_and_the_aanvraag_is_there(): void
    {
        Mail::fake();
        app(WebsiteSettings::class)->save([WebsiteSettings::COPY_TEXT => '']);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        app(WebsiteSettings::class)->save([WebsiteSettings::COPY_TEXT => 'Dank u wel.', WebsiteSettings::SEND_COPY => '0']);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        Mail::assertNothingQueued();
        $this->assertSame(2, Inquiry::query()->count());
    }

    public function test_an_aanvraag_keeps_where_the_visitor_came_from(): void
    {
        foreach ([
            ['from' => 'www.google.com', 'ad' => '1', 'campaign' => ' Voorjaar 2027 '],
            ['from' => 'www.google.com', 'campaign' => 'zonder advertentie'],
            ['from' => '', 'ad' => '1', 'campaign' => '<script>'],
            [],
        ] as $origin) {
            $this->postJson(self::ADDRESS, [...self::FORM, ...$origin])->assertOk();
        }
        $this->assertSame(
            ['Advertentie, campagne Voorjaar 2027', 'Google', 'Advertentie', ''],
            Inquiry::query()->orderBy('sequence')->get()->map(static fn (Inquiry $inquiry): string => $inquiry->origin())->all(),
        );
    }

    public function test_what_is_missing_or_wrong_is_told(): void
    {
        $this->postJson(self::ADDRESS, ['email' => 'bezoeker@example', 'photo' => $this->file('x.jpg', '<?php echo 1;')])->assertStatus(422)
            ->assertJsonPath('errors.first_name.0', 'Voornaam is verplicht.')
            ->assertJsonStructure(['errors' => ['last_name', 'email', 'message', 'photo']]);
        $this->postJson(self::ADDRESS, ['first_name' => ['x'], 'message' => ['x'], 'email' => ['x'], 'address' => ['x'], 'photo' => 'x'])->assertStatus(422);
        $this->post(self::ADDRESS, [])->assertStatus(422)->assertSee('Uw bericht is niet verstuurd. Voornaam is verplicht.');
        $this->assertSame(0, Inquiry::query()->count());
    }

    public function test_strange_characters_do_not_cost_the_aanvraag(): void
    {
        $this->postJson(self::ADDRESS, [...self::FORM, 'first_name' => str_repeat('é', 200), 'phone' => "06\t12\u{7}", 'message' => "a\u{0}b"])->assertOk();
        $inquiry = Inquiry::query()->sole();
        $this->assertSame([120, '06 12', 'a b'], [mb_strlen($inquiry->name), $inquiry->phone, $inquiry->message]);
    }

    public function test_without_javascript_the_visitor_goes_to_the_thanks_page(): void
    {
        $this->post(self::ADDRESS, self::FORM)->assertRedirect('/'.DatabasePages::THANKS);
        $this->assertSame(1, Inquiry::query()->count());
    }

    public function test_programs_and_repeating_are_stopped(): void
    {
        $this->postJson(self::ADDRESS, [...self::FORM, 'my_name' => 'x'])->assertOk();
        $this->assertSame(0, Inquiry::query()->count());

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        }
        $this->postJson(self::ADDRESS, self::FORM)->assertStatus(429)->assertJsonStructure(['errors' => ['form']]);
        $this->assertSame(5, Inquiry::query()->count());
    }

    public function test_an_ipv6_connection_counts_as_one_visitor(): void
    {
        $send = fn (string $address) => $this->withServerVariables(['REMOTE_ADDR' => $address])->postJson(self::ADDRESS, self::FORM);
        for ($i = 1; $i <= 5; $i++) {
            $send("2001:db8:1:1::{$i}")->assertOk();
        }
        $send('2001:db8:1:1:ffff::6')->assertStatus(429);
        $send('2001:db8:1:2::1')->assertOk();
    }

    public function test_after_many_photos_the_form_still_works_without_one(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$i}"])->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.200']);
        $this->postJson(self::ADDRESS, [...self::FORM, 'photo' => $this->photo()])->assertStatus(429)->assertJsonStructure(['errors' => ['photo']]);
        $this->postJson(self::ADDRESS, self::FORM)->assertOk();
        $this->assertSame(60, InquiryPhoto::query()->count());
    }

    public function test_the_address_of_a_postcode_is_found(): void
    {
        $this->pdok();
        $find = fn (string $postcode, string $number, string $suffix = '') => $this->getJson('/contact/adres?'.http_build_query(['postcode' => $postcode, 'house_number' => $number, 'suffix' => $suffix]))->assertOk();

        $find('1234 ab', '1')->assertExactJson(['address' => 'Dorpsstraat 1, 1234 AB Voorbeeld', 'message' => null])->assertCookieMissing('laravel_session');
        foreach ([['12a', ''], ['12', 'A'], ['12', '-a']] as [$number, $suffix]) {
            $find('1234AB', $number, $suffix)->assertJsonPath('address', 'Dorpsstraat 12A, 1234 AB Voorbeeld');
        }
        Http::assertSentCount(2);
        $find('1234AB', '12')->assertJsonPath('address', null)->assertJsonPath('message', 'Bij dit huisnummer hoort een toevoeging, bijvoorbeeld A.');
        $find('1234AB', '12', 'Z')->assertJsonPath('address', null);
        $find('9999ZZ', '1')->assertJsonPath('address', null);
        foreach ([['9000', '12'], ['1234AB', ''], ['1234AB', '123456'], ['1234SS', '1']] as [$postcode, $number]) {
            $find($postcode, $number)->assertJsonPath('address', null);
        }
        $this->getJson('/contact/adres?postcode[]=1234AB')->assertOk()->assertJsonPath('address', null);
        Http::assertSentCount(3);
    }

    public function test_looking_up_addresses_has_a_limit(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->getJson('/contact/adres')->assertOk();
        }
        $this->getJson('/contact/adres')->assertStatus(429)->assertJsonStructure(['message']);
    }

    /** The address was never required, and new buildings and Belgium are not in the BAG. */
    public function test_the_form_can_be_sent_with_any_address(): void
    {
        $this->pdok();
        $cases = [
            [['postcode' => '1234ab', 'house_number' => '12', 'suffix' => 'a'], 'Dorpsstraat 12A, 1234 AB Voorbeeld'],
            [['postcode' => '9999 ZZ', 'house_number' => '3', 'suffix' => ''], '9999 ZZ 3'],
            [['postcode' => '1234AB', 'house_number' => '1', 'address' => 'Voorbeeldlaan 5, 9000 Gent'], 'Voorbeeldlaan 5, 9000 Gent'],
            [['postcode' => '', 'house_number' => ''], ''],
        ];
        foreach ($cases as [$fields, $address]) {
            $this->postJson(self::ADDRESS, [...self::FORM, ...$fields])->assertOk();
            $this->assertSame($address, Inquiry::query()->latest('sequence')->firstOrFail()->address);
        }
    }

    public function test_the_form_can_be_sent_when_the_lookup_is_down(): void
    {
        Http::fake(['https://api.pdok.nl/*' => Http::sequence()->push('', 500)->pushFailedConnection()]);
        $this->getJson('/contact/adres?postcode=1234AB&house_number=1')->assertOk()->assertJsonPath('address', null);
        $this->postJson(self::ADDRESS, [...self::FORM, 'postcode' => '1234AB', 'house_number' => '1'])->assertOk();
        $this->assertSame('1234AB 1', Inquiry::query()->sole()->address);
    }

    public function test_without_keys_there_is_no_turnstile(): void
    {
        // Half filled in is off too.
        app(WebsiteSettings::class)->save([WebsiteSettings::TURNSTILE_KEY => '0x4AAAAAAAsitekey']);
        $this->send()->assertOk();
        Http::assertNothingSent();
    }

    public function test_a_form_without_a_good_token_is_refused(): void
    {
        $this->turnOn();
        $answers = [
            ['success' => false, 'error-codes' => ['invalid-input-response']],
            ['success' => false, 'error-codes' => ['timeout-or-duplicate']],
            [...self::GOOD, 'hostname' => 'example.com'],
            [...self::GOOD, 'action' => 'login'],
        ];
        $sequence = Http::sequence();
        foreach ($answers as $answer) {
            $sequence->push($answer);
        }
        Http::fake([self::VERIFY => $sequence->push(self::GOOD)]);
        foreach (array_keys($answers) as $visitor) {
            $this->withServerVariables(['REMOTE_ADDR' => "192.0.2.{$visitor}"])->send('token')->assertStatus(422)->assertJsonStructure(['errors' => ['form']]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.50']);
        foreach ([str_repeat('a', 2049), ['token'], 12] as $token) {
            $this->send($token)->assertStatus(422);
        }
        Http::assertSentCount(count($answers));
        $this->assertSame(0, Inquiry::query()->count());

        $this->send('token')->assertOk();
        Http::assertSent(static fn (Request $sent): bool => $sent->data() === ['secret' => self::SECRET, 'response' => 'token']);
        $this->assertSame(1, Inquiry::query()->count());
    }

    /** No visitor may be lost because of Cloudflare, and after one failure the next ones do not wait for it. */
    public function test_when_cloudflare_is_down_the_form_arrives(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => Http::sequence()->pushFailedConnection()->push(self::GOOD)]);
        $this->send()->assertOk();
        $this->send('token')->assertOk();
        Http::assertSentCount(1);
        $this->travel(61)->seconds();
        $this->send('token')->assertOk();
        Http::assertSentCount(2);
        $this->assertSame(3, Inquiry::query()->count());
    }

    /** The limit for the whole site is for forms that passed, and one visitor cannot keep the server busy with questions. */
    public function test_refused_forms_do_not_close_the_form_for_others(): void
    {
        $this->turnOn();
        Http::fake([self::VERIFY => static fn (Request $sent) => Http::response(
            $sent->data()['response'] === 'good' ? self::GOOD : ['success' => false, 'error-codes' => ['invalid-input-response']],
        )]);
        for ($i = 0; $i < 310; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.'.intdiv($i, 250).'.'.($i % 250 + 1)])->send('bad')->assertStatus(422);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1'])->send('good')->assertOk();

        $asked = count(Http::recorded());
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.2']);
        for ($i = 0; $i < 5; $i++) {
            $this->send('bad')->assertStatus(422);
        }
        $this->send('bad')->assertStatus(429);
        Http::assertSentCount($asked + 5);
    }

    /** @return TestResponse<Response> */
    private function send(mixed $token = null): TestResponse
    {
        return $this->postJson(self::ADDRESS, [...self::FORM, ...($token === null ? [] : [Turnstile::FIELD => $token])]);
    }

    private function turnOn(): void
    {
        app(WebsiteSettings::class)->save([WebsiteSettings::TURNSTILE_KEY => '0x4AAAAAAAsitekey', WebsiteSettings::TURNSTILE_SECRET => self::SECRET]);
    }

    /** 1234 AB has number 1, and number 12 with only the additions A and B. */
    private function pdok(): void
    {
        $address = static fn (string $letter): array => ['straatnaam' => 'Dorpsstraat', 'huisletter' => $letter, 'woonplaatsnaam' => 'Voorbeeld'];
        Http::fake(['https://api.pdok.nl/*' => static fn (Request $sent) => Http::response(['response' => ['docs' => match (true) {
            ! str_contains($sent->url(), 'fq=postcode%3A1234AB') => [],
            str_ends_with($sent->url(), 'fq=huisnummer%3A1') => [$address('')],
            default => [$address('A'), $address('B')],
        }]])]);
    }

    /**
     * @param  array<Address>  $addresses
     * @return list<string>
     */
    private function addresses(array $addresses): array
    {
        return array_values(array_map(static fn ($address): string => $address->getAddress(), $addresses));
    }

    private function png(): string
    {
        return (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    }

    private function photo(): UploadedFile
    {
        return $this->file('tuin.png', $this->png());
    }

    private function file(string $name, string $content): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'test');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }
}
