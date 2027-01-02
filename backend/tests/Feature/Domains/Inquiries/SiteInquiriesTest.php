<?php

namespace Tests\Feature\Domains\Inquiries;

use App\Domains\Inquiries\Inquiry;
use App\Domains\Inquiries\InquiryPhoto;
use App\Domains\Inquiries\Sites\RequireServiceToken;
use App\Domains\Inquiries\Sites\RequireShopToken;
use App\Domains\Inquiries\Sites\ServiceToken;
use App\Domains\Inquiries\Sites\ShopToken;
use App\Domains\Klanten\Customer;
use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Settings\Settings;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\WithPushPhone;
use Tests\TestCase;

/** Aanvragen that a site passes on with its own token (Melding: TAK-0622, ADR 0191). */
final class SiteInquiriesTest extends TestCase
{
    use RefreshDatabase, WithPushPhone;

    private const string SERVICE = '/api/site-inquiries/aquatechservice';

    /** The smallest picture there is: a GIF of one pixel. */
    private const string GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

    protected function setUp(): void
    {
        parent::setUp();
        $this->forget();
    }

    protected function tearDown(): void
    {
        $this->forget();
        parent::tearDown();
    }

    /** The hash and the limits are in the file cache, which outlives a test. */
    private function forget(): void
    {
        Cache::store('file')->forget(ServiceToken::CACHE_KEY);
        Cache::store('file')->forget(ShopToken::CACHE_KEY);
        foreach ([true, false] as $valid) {
            RequireServiceToken::limiter()->clear(RequireServiceToken::key('127.0.0.1', $valid));
            RequireShopToken::limiter()->clear(RequireShopToken::key('127.0.0.1', $valid));
        }
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function input(array $extra = []): array
    {
        return ['key' => 'request-7', 'kind' => 'aanvraag', 'name' => 'Els Gazon', 'email' => 'Els@Example.nl', 'phone' => '0612345678',
            'address' => 'Dorpsstraat 1, Nunspeet', 'message' => "Graag een offerte.\r\nVoor de voortuin.", 'sent_at' => '2026-12-30T10:00:00+01:00', ...$extra];
    }

    private function serviceToken(): string
    {
        return app(ServiceToken::class)->generate();
    }

    public function test_only_the_token_of_the_site_itself_opens_its_address(): void
    {
        $this->postJson(self::SERVICE, $this->input())->assertUnauthorized();
        $service = $this->serviceToken();
        $shop = app(ShopToken::class)->generate();

        $this->withToken($shop)->postJson(self::SERVICE, $this->input())->assertUnauthorized();
        $this->withToken($service)->postJson('/api/site-inquiries/aquatechshop', $this->input())->assertUnauthorized();
        $this->withToken($service)->postJson('/api/site-inquiries/elders', $this->input())->assertNotFound();
        // The token only adds: it opens no list.
        $this->withToken($service)->getJson('/api/inquiries')->assertUnauthorized();
        $this->assertSame(0, Inquiry::query()->count());

        $this->withToken($shop)->postJson('/api/site-inquiries/aquatechshop', $this->input())->assertCreated()->assertExactJson(['number' => 'SH-1001']);
    }

    public function test_an_aanvraag_arrives_with_its_customer_and_the_moment_it_was_sent(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $customer = new Customer;
        $customer->forceFill(['name' => 'Els Gazon', 'email' => 'els@example.nl'])->save();

        $this->withToken($this->serviceToken())->postJson(self::SERVICE, $this->input(['name' => str_repeat('a', 300)]))
            ->assertCreated()->assertExactJson(['number' => 'AS-1001']);

        $inquiry = Inquiry::query()->sole();
        $this->assertSame(['aquatechservice', 'nieuw', 'els@example.nl', 'Dorpsstraat 1, Nunspeet', "Graag een offerte.\nVoor de voortuin.", $customer->id, 120],
            [$inquiry->site, $inquiry->status, $inquiry->email, $inquiry->address, $inquiry->message, $inquiry->customer_id, strlen($inquiry->name)]);
        $this->assertSame('2026-12-30T09:00:00+00:00', $inquiry->created_at?->utc()->toIso8601String());
    }

    /** Melding: TAK-0665. */
    public function test_a_new_aanvraag_notifies_once_and_only_who_may_answer_it_in_the_mobile_app(): void
    {
        $this->travelTo('2026-12-30 12:00:00');
        $may = User::factory()->withRights('klanten.inzien', 'klanten.bewerken', 'mobiel.klanten')->create();
        foreach ([$may, User::factory()->withRights('klanten.inzien', 'mobiel.klanten')->create(), User::factory()->withRights('klanten.inzien', 'klanten.bewerken', 'mobiel.planning')->create()] as $user) {
            $this->giveAPhone($user);
        }
        Queue::fake([SendWebPush::class]);
        $token = $this->serviceToken();
        // The site tries again when it did not hear back.
        $this->withToken($token)->postJson(self::SERVICE, $this->input())->assertCreated();
        $this->withToken($token)->postJson(self::SERVICE, $this->input())->assertSuccessful();
        // One the site could not pass on for days is no news any more.
        $this->withToken($token)->postJson(self::SERVICE, $this->input(['key' => 'request-8', 'sent_at' => '2026-12-28T10:00:00Z']))->assertCreated();

        $inquiry = Inquiry::query()->latest()->firstOrFail();
        $this->assertSame([[$may->id, 'Nieuwe aanvraag '.$inquiry->number(), 'Aquatechservice · '.Inquiry::KINDS['aanvraag'], '/aanvragen/'.$inquiry->id]], $this->notifications());
    }

    public function test_a_moment_that_cannot_be_right_counts_as_now(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $token = $this->serviceToken();
        foreach (['2030-01-01T00:00:00Z', '2020-01-01T00:00:00Z'] as $key => $moment) {
            $this->withToken($token)->postJson(self::SERVICE, $this->input(['key' => "k{$key}", 'sent_at' => $moment]))->assertCreated();
        }
        $this->assertSame(2, Inquiry::query()->where('created_at', now())->count());
    }

    public function test_the_same_key_arrives_once_also_when_the_site_tries_again(): void
    {
        $token = $this->serviceToken();
        $this->withToken($token)->postJson(self::SERVICE, $this->input())->assertCreated();
        $this->withToken($token)->postJson(self::SERVICE, $this->input(['message' => 'Nog een keer verstuurd.']))->assertOk()->assertExactJson(['number' => 'AS-1001']);
        $this->withToken($token)->postJson(self::SERVICE, $this->input(['key' => 'request-8']))->assertCreated()->assertExactJson(['number' => 'AS-1002']);
        $this->assertSame(2, Inquiry::query()->count());
    }

    public function test_the_photo_is_kept_encrypted_and_only_staff_see_it(): void
    {
        $gif = (string) base64_decode(self::GIF, true);
        $this->withToken($this->serviceToken())->post(self::SERVICE, $this->input(['photo' => UploadedFile::fake()->createWithContent('tuin.jpg', $gif)]), ['Accept' => 'application/json'])->assertCreated();
        $inquiry = Inquiry::query()->sole();
        $this->assertStringNotContainsString('GIF89a', (string) base64_decode(InquiryPhoto::query()->sole()->image, true));

        $url = "/api/inquiries/{$inquiry->id}/photo";
        $this->flushHeaders()->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('klant')->create())->getJson($url)->assertForbidden();
        $this->actingAs(User::factory()->withRights('klanten.inzien')->create());
        $this->getJson("/api/inquiries/{$inquiry->id}")->assertOk()->assertJsonPath('inquiry.photo', 'image/gif')->assertJsonPath('inquiry.address', 'Dorpsstraat 1, Nunspeet');
        $answer = $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/gif')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame($gif, $answer->getContent());

        $inquiry->delete();
        $this->assertSame(0, InquiryPhoto::query()->count());
    }

    public function test_the_photo_of_another_organisation_is_not_found(): void
    {
        $gif = (string) base64_decode(self::GIF, true);
        $this->withToken($this->serviceToken())->post(self::SERVICE, $this->input(['photo' => UploadedFile::fake()->createWithContent('tuin.gif', $gif)]), ['Accept' => 'application/json'])->assertCreated();
        $url = '/api/inquiries/'.Inquiry::query()->sole()->id.'/photo';
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();

        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('inquiries')->update(['tenant_id' => $other->id]);
        DB::table('inquiry_photos')->update(['tenant_id' => $other->id]);

        $this->getJson($url)->assertNotFound();
    }

    public function test_a_file_that_is_no_photo_is_left_out_and_the_message_still_arrives(): void
    {
        $html = UploadedFile::fake()->createWithContent('tuin.jpg', '<html><script>alert(1)</script></html>');
        $this->withToken($this->serviceToken())->post(self::SERVICE, $this->input(['photo' => $html]), ['Accept' => 'application/json'])->assertCreated();
        $inquiry = Inquiry::query()->sole();
        $this->assertSame(0, InquiryPhoto::query()->count());
        $this->actingAs(User::factory()->admin()->create())->getJson("/api/inquiries/{$inquiry->id}/photo")->assertNotFound();
    }

    public function test_a_photo_that_is_too_large_or_a_broken_character_does_not_cost_the_message(): void
    {
        $large = UploadedFile::fake()->createWithContent('tuin.gif', base64_decode(self::GIF, true).str_repeat('x', InquiryPhoto::MAX_BYTES));
        $this->withToken($this->serviceToken())->post(self::SERVICE, $this->input(['photo' => $large, 'message' => "Tuin \xC3 achter"]), ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame('Tuin ? achter', Inquiry::query()->sole()->message);
        $this->assertSame(0, InquiryPhoto::query()->count());
    }

    public function test_the_database_itself_refuses_the_same_key_twice(): void
    {
        $this->withToken($this->serviceToken())->postJson(self::SERVICE, $this->input())->assertCreated();
        $this->expectException(UniqueConstraintViolationException::class);
        Inquiry::query()->sole()->replicate(['words'])->forceFill(['sequence' => 2000])->save();
    }

    public function test_a_heic_photo_of_a_phone_is_a_download(): void
    {
        $heic = "\x00\x00\x00\x18ftypheic".str_repeat("\x00", 40);
        $this->withToken($this->serviceToken())->post(self::SERVICE, $this->input(['photo' => UploadedFile::fake()->createWithContent('tuin.heic', $heic)]), ['Accept' => 'application/json'])->assertCreated();
        $this->actingAs(User::factory()->admin()->create())->get('/api/inquiries/'.Inquiry::query()->sole()->id.'/photo')
            ->assertOk()->assertHeader('Content-Disposition', 'attachment; filename="AS-1001.heic"');
    }

    public function test_wrong_input_is_refused(): void
    {
        $this->withToken($this->serviceToken())->postJson(self::SERVICE, ['key' => 'a b', 'kind' => 'x', 'name' => '', 'email' => 'geen', 'message' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['key', 'kind', 'name', 'email', 'message']);
    }

    public function test_a_site_can_not_flood_the_hub(): void
    {
        $token = $this->serviceToken();
        for ($i = 0; $i < RequireServiceToken::PER_MINUTE; $i++) {
            RequireServiceToken::limiter()->hit(RequireServiceToken::key('127.0.0.1', true), 60);
        }
        $this->withToken($token)->postJson(self::SERVICE, $this->input())->assertTooManyRequests();
    }

    public function test_only_an_administrator_makes_a_token_and_it_is_shown_once(): void
    {
        $url = '/api/admin/inquiry-tokens/aquatechservice';
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('klanten.bewerken')->create());
        $this->getJson($url)->assertForbidden();
        $this->postJson($url)->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/admin/inquiry-tokens/elders')->assertNotFound();
        $this->getJson($url)->assertOk()->assertExactJson(['set' => false, 'set_at' => null]);
        $token = $this->postJson($url)->assertCreated()->json('token');
        $this->assertIsString($token);
        $this->getJson($url)->assertOk()->assertJsonPath('set', true)->assertJsonMissingPath('token');
        $this->getJson('/api/admin/inquiry-tokens/aquatechshop')->assertJsonPath('set', false);
        $this->assertStringNotContainsString($token, (string) json_encode((new Settings)->array('inquiriesServiceApi')));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'aanvragen_token')->count());
    }
}
