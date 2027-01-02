<?php

namespace Tests\Feature\Domains\Inquiries;

use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryFile;
use App\Domains\Inquiries\InquiryMessage;
use App\Domains\Inquiries\InquiryPersonData;
use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Domains\Inquiries\Mail\Jobs\SendInquiryReplyJob;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Settings\DocumentLayout;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WithPushPhone;
use Tests\TestCase;

/**
 * The conversation of an aanvraag by mail (ADR 0193, Melding: TAK-0626), against a small copy of the mailboxes in
 * Microsoft Graph: what arrives lands once with the right aanvraag, and a reply goes out once.
 */
final class InquiryMailTest extends TestCase
{
    use RefreshDatabase, WithPushPhone;

    /** @var array<string, list<array<string, mixed>>> mailbox => the mails in its inbox */
    private array $inbox = [];

    /** @var list<string> */
    private array $moved = [];

    /** @var array<string, array{draft: bool, answers: ?string, content: array<array-key, mixed>}> */
    private array $outgoing = [];

    private int $failSends = 0;

    private bool $refuse = false;

    protected function setUp(): void
    {
        parent::setUp();
        $settings = new Settings;
        $settings->set('inquiryMailTenantId', '0193a1c2-7d4e-7f00-8a00-00000000d001');
        $settings->set('inquiryMailClientId', '0193a1c2-7d4e-7f00-8a00-00000000d002');
        $settings->set('inquiryMailSecret', 'een-geheim-van-de-app');
        Http::fake(['login.microsoftonline.com/*' => Http::response(['access_token' => 'token', 'expires_in' => 3600]), 'graph.microsoft.com/*' => $this->graph(...)]);
    }

    private function graph(Request $request): mixed
    {
        if ($this->refuse) {
            return Http::response(['error' => ['code' => 'ErrorAccessDenied', 'message' => 'geheime uitleg']], 403);
        }
        preg_match('#^/v1\.0/users/([^/]+)(/.*)$#', (string) parse_url($request->url(), PHP_URL_PATH), $parts);
        $box = rawurldecode($parts[1] ?? '');
        $path = $parts[2] ?? '';
        $method = $request->method();
        if ($path === '/mailFolders/inbox/messages') {
            return Http::response(['value' => $this->inbox[$box] ?? []]);
        }
        if ($path === '/mailFolders') {
            return Http::response($method === 'GET' ? ['value' => []] : ['id' => 'map']);
        }
        if (preg_match('#^/messages/([^/]+)/move$#', $path, $id) === 1) {
            $this->assertSame('map', $request['destinationId']);
            $this->moved[] = $id[1];
            $this->inbox[$box] = array_values(array_filter($this->inbox[$box] ?? [], static fn (array $mail): bool => $mail['id'] !== $id[1]));

            return Http::response(['id' => $id[1]], 201);
        }
        if (str_ends_with($path, '/attachments')) {
            return Http::response(['value' => [
                ['@odata.type' => '#microsoft.graph.fileAttachment', 'id' => 'f1', 'name' => 'tuin.html', 'size' => 30, 'isInline' => false],
                ['@odata.type' => '#microsoft.graph.fileAttachment', 'id' => 'f2', 'name' => 'logo.png', 'size' => 900, 'isInline' => true],
                ['@odata.type' => '#microsoft.graph.itemAttachment', 'id' => 'f4', 'name' => 'Doorgestuurde mail', 'size' => 40, 'isInline' => false],
                ['@odata.type' => '#microsoft.graph.fileAttachment', 'id' => 'f3', 'name' => 'film.mp4', 'size' => 99_000_000, 'isInline' => false],
            ]]);
        }
        if (str_ends_with($path, '/attachments/f1/$value')) {
            return Http::response('<script>alert(1)</script>');
        }
        if ($path === '/messages' || preg_match('#^/messages/([^/]+)/createReply$#', $path, $answers) === 1) {
            $id = 'uit-'.(count($this->outgoing) + 1);
            $this->outgoing[$id] = ['draft' => true, 'answers' => $answers[1] ?? null, 'content' => []];

            return Http::response(['id' => $id, 'internetMessageId' => "<{$id}@hub>", 'conversationId' => 'gesprek-'.($answers[1] ?? $id)], 201);
        }
        if (preg_match('#^/messages/(uit-\d+)(/send)?$#', $path, $id) === 1) {
            if (! isset($this->outgoing[$id[1]])) {
                return Http::response(['error' => ['code' => 'ErrorItemNotFound']], 404);
            }
            if ($method === 'PATCH') {
                $this->outgoing[$id[1]]['content'] = $request->data();
            } elseif (isset($id[2])) {
                if ($this->failSends-- > 0) {
                    return Http::response(['error' => ['code' => 'ErrorServerBusy']], 503);
                }
                $this->outgoing[$id[1]]['draft'] = false;

                return Http::response('', 202);
            }

            return Http::response(['isDraft' => $this->outgoing[$id[1]]['draft']]);
        }

        return Http::response(['error' => ['code' => 'Unexpected '.$method.' '.$path]], 500);
    }

    /** @param  array<string, mixed>  $extra */
    private function mail(string $id, string $subject, string $from = 'jan@example.nl', array $extra = [], string $site = Inquiry::SERVICE): void
    {
        $this->inbox[Inquiry::SITES[$site]['mailbox']][] = [
            'id' => $id, 'internetMessageId' => "<{$id}@klant>", 'conversationId' => 'gesprek-'.$id, 'subject' => $subject, 'receivedDateTime' => '2026-12-31T09:00:00Z',
            'from' => ['emailAddress' => ['name' => 'Jan Tuin', 'address' => $from]], 'uniqueBody' => ['contentType' => 'text', 'content' => "Hallo,\r\nEen vraag."], 'hasAttachments' => false, ...$extra,
        ];
    }

    private function read(): void
    {
        app(InquiryConversation::class)->readAll();
    }

    private function inquiry(string $site = Inquiry::SERVICE): Inquiry
    {
        return app(Inquiries::class)->receive($site, ['kind' => 'aanvraag', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => null, 'reference' => null, 'message' => 'Hoeveel sproeiers?']);
    }

    /** @return TestResponse<Response> */
    private function reply(Inquiry $inquiry, string $status = 'wacht_op_klant'): TestResponse
    {
        return $this->postJson("/api/inquiries/{$inquiry->id}/replies", ['message' => "Beste Jan,\n\nAcht <stuks>.", 'status' => $status]);
    }

    public function test_a_new_mail_becomes_an_aanvraag_once_and_leaves_the_inbox(): void
    {
        $this->mail('m1', 'Offerte tuin');
        $this->mail('m2', 'Bestelling', 'els@example.nl', site: Inquiry::SHOP);
        $this->read();

        $inquiry = Inquiry::query()->where('site', Inquiry::SERVICE)->sole();
        $this->assertSame(['AS-1001', 'mail', 'jan@example.nl', 'Jan Tuin', "Offerte tuin\nHallo,\nEen vraag.", 'nieuw'], [$inquiry->number(), $inquiry->kind, $inquiry->email, $inquiry->name, $inquiry->message, $inquiry->status]);
        $this->assertSame('SH-1001', Inquiry::query()->where('site', Inquiry::SHOP)->sole()->number());
        $this->assertSame(['m1', 'm2'], collect($this->moved)->sort()->values()->all());

        // Moving failed the first time: the mail is still in the inbox and does not arrive twice.
        $this->mail('m1', 'Offerte tuin');
        $this->read();
        $this->assertSame(2, Inquiry::query()->count());
        $this->assertSame([], $this->inbox[Inquiry::SITES[Inquiry::SERVICE]['mailbox']]);
    }

    public function test_a_long_name_or_none_never_keeps_a_mail_out_of_the_hub(): void
    {
        $sender = static fn (string $name): array => ['from' => ['emailAddress' => ['name' => $name, 'address' => 'jan@example.nl']]];
        $this->mail('m1', 'Lang', extra: $sender(str_repeat('é', 400)));
        $this->mail('m2', 'Leeg', extra: $sender(''));
        $this->mail('m3', 'Adres', extra: $sender("'Jan@Example.nl'"));
        $this->read();

        $names = Inquiry::query()->orderBy('sequence')->pluck('name')->all();
        // The address is not the name: a role that may not see contact details would read it there.
        $this->assertSame([str_repeat('é', 120), 'Onbekende afzender', 'Onbekende afzender'], $names);
        $this->assertSame(['', ''], InquiryMessage::query()->whereIn('subject', ['Leeg', 'Adres'])->pluck('name')->all());
        $this->assertSame([], $this->inbox[Inquiry::SITES[Inquiry::SERVICE]['mailbox']]);
    }

    public function test_a_reply_fits_also_with_a_very_long_subject(): void
    {
        $inquiry = $this->inquiry();
        $this->mail('m1', 'Antw: [AS-1001] '.str_repeat('a', 300));
        $this->mail('m2', 'Antw: '.str_repeat('b', 242).'AS-1001', 'jan@example.nl', ['receivedDateTime' => '2026-12-31T10:00:00Z', 'conversationId' => 'gesprek-m1']);
        $this->read();
        $this->actingAs(User::factory()->admin()->create());
        $this->reply($inquiry)->assertCreated();
        $subject = $inquiry->messages()->where('direction', InquiryMessage::OUT)->sole()->subject;
        $this->assertLessThanOrEqual(255, mb_strlen($subject));
        $this->assertStringEndsWith(' [AS-1001]', $subject);
    }

    public function test_the_mails_of_somebody_in_the_aanvraag_of_another_are_found_and_deleted(): void
    {
        $inquiry = $this->inquiry();
        $this->mail('m1', 'Vraag [AS-1001]');
        $this->mail('m2', 'RE: Vraag', 'buur@example.nl', ['conversationId' => 'gesprek-m1']);
        $this->read();
        $source = app(InquiryPersonData::class);

        $mails = $source->sheets('Buur@example.nl')[1]->rows;
        $this->assertCount(1, $mails);
        $this->assertContains('buur@example.nl', $mails[0]);
        $this->assertSame(['inquiry_messages' => 1, 'inquiries' => 0], $source->anonymize('buur@example.nl'));
        $this->assertSame(['jan@example.nl'], $inquiry->messages()->pluck('email')->all());
    }

    public function test_an_answer_lands_with_its_aanvraag_and_opens_it_again(): void
    {
        $inquiry = $this->inquiry();
        $handler = User::factory()->admin()->create();
        $inquiry->forceFill(['status' => 'afgehandeld', 'closed_at' => now(), 'assigned_to' => $handler->id])->save();
        $this->mail('m1', 'RE: Je aanvraag [as-1001]', 'JAN@example.nl');
        $this->read();

        $inquiry->refresh();
        $this->assertSame(['in_behandeling', null, 1], [$inquiry->status, $inquiry->closed_at, $inquiry->messages()->count()]);

        // Somebody else in the same conversation, without the number.
        $this->mail('m2', 'RE: Je aanvraag', 'buur@example.nl', ['conversationId' => 'gesprek-m1']);
        $this->read();
        $this->assertSame([1, 2], [Inquiry::query()->count(), $inquiry->messages()->count()]);
    }

    /** Melding: TAK-0665: a tap on the notification opens the aanvraag in the mobile app. */
    public function test_a_new_mail_and_an_answer_notify_and_open_the_aanvraag(): void
    {
        $this->travelTo('2026-12-31T10:00:00Z');
        $handler = User::factory()->admin()->create();
        $this->giveAPhone($handler);
        Queue::fake([SendWebPush::class]);
        $this->mail('m1', 'Offerte tuin');
        $this->mail('m2', 'Afwezig', 'piet@example.nl', ['internetMessageHeaders' => [['name' => 'auto-submitted', 'value' => 'auto-replied']]]);
        $this->mail('m3', 'Oude vraag', 'kees@example.nl', ['receivedDateTime' => '2026-12-28T09:00:00Z']);
        $this->read();
        $inquiry = Inquiry::query()->where('email', 'jan@example.nl')->sole();
        // An automatic mail and an old one are no news.
        $new = [$handler->id, 'Nieuwe aanvraag '.$inquiry->number(), 'Aquatechservice · '.Inquiry::KINDS['mail'], '/aanvragen/'.$inquiry->id];
        $this->assertSame([$new], $this->notifications());

        $inquiry->forceFill(['assigned_to' => $handler->id])->save();
        $this->mail('m4', 'RE: Offerte tuin ['.$inquiry->number().']');
        $this->read();
        $this->assertSame([$new, [$handler->id, 'Antwoord op '.$inquiry->number(), 'De klant heeft geantwoord op een aanvraag die jij behandelt.', '/aanvragen/'.$inquiry->id]], $this->notifications());

        // Without the screen Aanvragen in the mobile app, a tap opens Start.
        $limited = User::factory()->withRights('klanten.inzien', 'klanten.bewerken', 'mobiel.planning')->create();
        $this->giveAPhone($limited);
        $inquiry->forceFill(['assigned_to' => $limited->id])->save();
        $this->mail('m5', 'RE: Offerte tuin ['.$inquiry->number().']');
        $this->read();
        $this->assertSame([$limited->id, '/'], [$this->notifications()[2][0], $this->notifications()[2][3]]);
    }

    public function test_a_stranger_who_guesses_a_number_does_not_get_into_the_aanvraag(): void
    {
        $inquiry = $this->inquiry();
        $this->mail('m1', 'Over AS-1001', 'vreemde@example.nl');
        // The number of another site.
        $this->mail('m2', 'Over AS-1001', site: Inquiry::SHOP);
        $this->read();

        $this->assertSame(0, $inquiry->messages()->count());
        $this->assertSame(3, Inquiry::query()->count());
    }

    public function test_an_automatic_answer_changes_no_status_and_a_failed_delivery_is_kept_with_the_aanvraag(): void
    {
        $inquiry = $this->inquiry();
        $inquiry->forceFill(['status' => 'wacht_op_klant'])->save();
        $automatic = ['internetMessageHeaders' => [['name' => 'auto-submitted', 'value' => 'auto-replied']]];
        $this->mail('m1', 'Afwezig: [AS-1001]', extra: $automatic);
        $this->mail('m2', 'Undeliverable: [AS-1001]', 'postmaster@example.nl', $automatic);
        $this->read();

        $this->assertSame('wacht_op_klant', $inquiry->refresh()->status);
        $this->assertSame([true, true], $inquiry->messages()->pluck('automatic')->all());
    }

    public function test_files_are_kept_encrypted_and_only_come_out_as_a_download(): void
    {
        $this->mail('m1', 'Tuin', extra: ['hasAttachments' => true]);
        $this->read();
        $inquiry = Inquiry::query()->sole();
        $file = InquiryFile::query()->sole();
        $this->assertSame('tuin.html', $file->name);
        $this->assertStringNotContainsString('script', $file->content);
        $this->assertStringContainsString('[Niet in de Hub, staat nog in het postvak in de map Geïmporteerd: Doorgestuurde mail, film.mp4]', $inquiry->messages()->sole()->body);

        $url = "/api/inquiries/{$inquiry->id}/files/{$file->id}";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('artikelen.inzien')->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->withRights('klanten.inzien')->create());
        $this->getJson("/api/inquiries/{$this->inquiry()->id}/files/{$file->id}")->assertNotFound();
        $answer = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/octet-stream')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('attachment;', (string) $answer->headers->get('Content-Disposition'));
        $this->assertSame('<script>alert(1)</script>', $answer->getContent());
        // The address of a customer stays hidden for who may not see it.
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertOk()->assertJsonPath('inquiry.messages.0.files.0.name', 'tuin.html')->assertJsonMissing(['email' => 'jan@example.nl']);
    }

    public function test_a_reply_goes_out_in_the_conversation_of_the_customer(): void
    {
        $this->mail('m1', 'Offerte tuin');
        $this->read();
        $inquiry = Inquiry::query()->sole();
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->reply($inquiry)->assertCreated()->assertJsonPath('inquiry.status', 'wacht_op_klant')->assertJsonPath('inquiry.assigned_to', $user->id);

        $sent = $this->outgoing['uit-1'];
        $this->assertSame([false, 'm1'], [$sent['draft'], $sent['answers']]);
        $this->assertSame('Re: Offerte tuin [AS-1001]', $sent['content']['subject']);
        $this->assertSame('jan@example.nl', data_get($sent, 'content.toRecipients.0.emailAddress.address'));
        $this->assertSame([], $sent['content']['ccRecipients']);
        $this->assertStringContainsString('Acht &lt;stuks&gt;.', json_encode($sent, JSON_THROW_ON_ERROR));
        $this->assertSame('verzonden', $inquiry->messages()->where('direction', 'uit')->sole()->status);
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), 'aanvraag%40aquatechservice.nl/messages/uit-1/send'));
    }

    /** Melding: TAK-0696, TAK-0697: each website its own logo, name and address, and the logo from that website when this Hub shows it. */
    public function test_a_reply_has_the_logo_and_details_of_the_website_it_is_about(): void
    {
        config(['app.url' => 'https://hub.example.test', 'website.hosts' => ['aquatechservice.nl', 'www.aquatechservice.nl']]);
        $settings = new Settings;
        $settings->set('quoteProfile', ['phone' => '0341 000000', 'email' => 'info@aquatechservice.nl', 'website' => 'iets-anders.example']);
        $this->actingAs(User::factory()->admin()->create());
        $this->reply($this->inquiry())->assertCreated();
        $this->reply($this->inquiry(Inquiry::SHOP))->assertCreated();
        config(['website.hosts' => []]);
        $this->reply($this->inquiry())->assertCreated();
        (new DocumentLayout($settings))->save(['companyPhone' => '0341 111111'] + (new DocumentLayout($settings))->get(DocumentLayout::TRADE), DocumentLayout::TRADE);
        $this->reply($this->inquiry(Inquiry::SHOP))->assertCreated();

        [$service, $shop, $elsewhere, $ownPhone] = array_map(static function (array $mail): string {
            $html = data_get($mail, 'content.body.content');

            return is_string($html) ? $html : '';
        }, array_values($this->outgoing));

        $this->assertMatchesRegularExpression('#<img src="https://aquatechservice\.nl/storage/mail-logo/[a-f0-9]{40}\.png"[^>]* alt="AquaTechService"#', $service);
        $this->assertStringContainsString('AquaTechService · 0341 000000 · info@aquatechservice.nl · aquatechservice.nl<', $service);
        $this->assertStringNotContainsStringIgnoringCase('aquatechshop', $service);

        $this->assertStringContainsString('<img src="https://hub.example.test/assets/aquatechshop-logo.png" width="199" height="40" alt="Aquatechshop"', $shop);
        $this->assertStringContainsString('bgcolor="#ffffff"', $shop);
        $this->assertStringContainsString('>Aquatechshop · aquatechshop.nl<', $shop);
        $this->assertStringNotContainsStringIgnoringCase('aquatechservice', $shop);
        $this->assertStringNotContainsString('0341 000000', $shop);
        $this->assertStringContainsString('>Aquatechshop · 0341 111111 · aquatechshop.nl<', $ownPhone);

        $this->assertStringContainsString('<img src="https://hub.example.test/api/mail-logo/', $elsewhere);
    }

    /** The mail takes the size of the logo from MailSite, so that must be the size of the file. */
    public function test_the_logo_of_the_shop_is_there_in_the_size_of_the_mail(): void
    {
        $size = getimagesize(base_path('../frontend/shop-assets/aquatechshop-logo.png'));
        $this->assertSame([432, 87], [$size[0] ?? 0, $size[1] ?? 0]);
    }

    /** Melding: TAK-0665: on a phone the answer can get lost, and then the same reply is sent again. */
    public function test_the_same_reply_sent_again_mails_the_customer_once(): void
    {
        $inquiry = $this->inquiry();
        $this->actingAs(User::factory()->admin()->create());
        $this->withHeader('Idempotency-Key', 'a1b2c3d4-e5f6');
        $first = $this->reply($inquiry)->assertCreated();
        $this->reply($inquiry)->assertCreated()->assertHeader('Idempotent-Replay', 'true')->assertJsonPath('inquiry.messages.0.id', $first->json('inquiry.messages.0.id'));
        $this->assertSame([1, 1], [$inquiry->messages()->count(), count($this->outgoing)]);

        // The same key for another text is a mistake, not a new mail.
        $this->reply($inquiry, 'afgehandeld')->assertConflict();
        $this->withHeader('Idempotency-Key', 'a1b2c3d4-e5f7');
        $this->reply($inquiry)->assertCreated();
        $this->assertCount(2, $this->outgoing);
    }

    public function test_a_customer_without_a_name_is_not_called_unknown_in_the_reply(): void
    {
        $this->mail('m1', 'Vraag', extra: ['from' => ['emailAddress' => ['name' => '', 'address' => 'jan@example.nl']]]);
        $this->read();
        $this->actingAs(User::factory()->admin()->create());
        $this->reply(Inquiry::query()->sole())->assertCreated();
        $this->assertSame('jan@example.nl', data_get($this->outgoing['uit-1'], 'content.toRecipients.0.emailAddress.name'));
    }

    public function test_a_reply_to_a_form_is_a_new_mail_and_closing_works(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->reply($this->inquiry(Inquiry::SHOP), 'afgehandeld')->assertCreated()->assertJsonPath('inquiry.status', 'afgehandeld');
        $this->assertSame([null, 'Je aanvraag bij Aquatechshop [SH-1001]'], [$this->outgoing['uit-1']['answers'], $this->outgoing['uit-1']['content']['subject']]);
    }

    public function test_a_second_try_sends_one_mail(): void
    {
        Queue::fake();
        $inquiry = $this->inquiry();
        $this->actingAs(User::factory()->admin()->create());
        $this->reply($inquiry)->assertCreated()->assertJsonPath('inquiry.messages.0.status', 'wacht')->assertJsonPath('inquiry.messages.0.can_retry', false);
        $message = $inquiry->messages()->sole();
        $url = "/api/inquiries/{$inquiry->id}/replies/{$message->id}/retry";
        $this->postJson($url)->assertConflict();

        $job = new SendInquiryReplyJob($message->id);
        $this->failSends = 1;
        try {
            $job->handle(app(InquiryConversation::class));
            $this->fail('The failure has to reach the queue.');
        } catch (\RuntimeException $error) {
            $job->failed($error);
        }
        $this->assertSame(['mislukt', 'Microsoft weigerde het antwoord versturen (HTTP 503, ErrorServerBusy).'], [$message->refresh()->status, $message->error]);

        $this->postJson("/api/inquiries/{$this->inquiry()->id}/replies/{$message->id}/retry")->assertNotFound();
        $this->postJson($url)->assertOk()->assertJsonPath('inquiry.messages.0.status', 'wacht');
        $job->handle(app(InquiryConversation::class));
        // The answer got lost after sending: the same job runs once more.
        $message->refresh()->forceFill(['status' => InquiryMessage::WAITING])->save();
        $job->handle(app(InquiryConversation::class));
        $this->assertSame(['verzonden', 1], [$message->refresh()->status, count($this->outgoing)]);
        $sends = Http::recorded(static fn (Request $request): bool => str_ends_with($request->url(), '/send'));
        $this->assertCount(2, $sends);
    }

    public function test_replying_needs_the_right_and_a_valid_address(): void
    {
        $inquiry = $this->inquiry();
        $this->reply($inquiry)->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('klanten.inzien')->create());
        $this->reply($inquiry)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson("/api/inquiries/{$inquiry->id}/replies", ['message' => ' ', 'status' => 'nieuw'])->assertUnprocessable()->assertJsonValidationErrors(['message', 'status']);
        $inquiry->forceFill(['email' => 'geen adres'])->save();
        $this->reply($inquiry)->assertUnprocessable();
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertJsonPath('reply_blocked', 'Bij deze aanvraag staat geen geldig e-mailadres.');
        (new Settings)->set('inquiryMailSecret', '');
        $inquiry->forceFill(['email' => 'jan@example.nl'])->save();
        $this->reply($inquiry)->assertUnprocessable();
        $this->assertSame([[], 0], [$this->outgoing, InquiryMessage::query()->count()]);
    }

    public function test_a_test_server_never_touches_the_mailboxes(): void
    {
        config(['app.testdata' => true]);
        $this->mail('m1', 'Offerte');
        $this->read();
        $this->actingAs(User::factory()->admin()->create());
        $inquiry = $this->inquiry();
        $this->reply($inquiry)->assertUnprocessable();
        // A copy of production that brought a reply along that did not go out there.
        $message = new InquiryMessage;
        $message->forceFill(['inquiry_id' => $inquiry->id, 'direction' => InquiryMessage::OUT, 'status' => InquiryMessage::FAILED, 'name' => 'Hub', 'email' => 'hub@example.nl', 'subject' => 'Antwoord', 'body' => 'Tekst', 'sent_at' => now()])->save();
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertOk()->assertJsonPath('inquiry.messages.0.can_retry', false);
        $this->postJson("/api/inquiries/{$inquiry->id}/replies/{$message->id}/retry")->assertConflict();
        try {
            app(InquiryConversation::class)->send($message);
            $this->fail('A job that came along must not send either.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('testomgeving', $error->getMessage());
        }
        $this->postJson('/api/admin/inquiry-mail/setup')->assertConflict();
        Http::assertNothingSent();
    }

    public function test_a_mailbox_that_cannot_be_read_says_so_without_details(): void
    {
        $this->refuse = true;
        $this->read();
        $this->getJson('/api/admin/inquiry-mail')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create())->getJson('/api/admin/inquiry-mail')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $answer = $this->getJson('/api/admin/inquiry-mail')->assertOk()->assertJsonPath('configured', true)->assertJsonPath('boxes.0.error', 'Microsoft weigerde het postvak lezen (HTTP 403, ErrorAccessDenied).');
        $this->assertStringNotContainsString('geheim', (string) $answer->getContent());

        $this->refuse = false;
        $this->read();
        $this->getJson('/api/admin/inquiry-mail')->assertJsonPath('boxes.0.error', null);
        $this->assertNotNull(DB::table('settings')->where('key', 'inquiryMailState')->value('value'));
    }
}
