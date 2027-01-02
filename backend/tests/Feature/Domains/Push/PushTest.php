<?php

namespace Tests\Feature\Domains\Push;

use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Push\Push;
use App\Domains\Push\PushDevices;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushOutcome;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\PushTopic;
use App\Domains\Push\VapidKeys;
use App\Domains\Push\WebPushCrypto;
use App\Domains\ServiceRequests\ServiceRequestCreated;
use App\Domains\Team\UserAccess;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Push notifications in the mobile app (Melding: TAK-0146): registering a phone, the choices, the switches, the
 * triggers (work order planned, Aandacht nodig, new melding) and sending to the push service.
 */
final class PushTest extends TestCase
{
    use RefreshDatabase;

    private const string ENDPOINT = 'https://fcm.googleapis.com/fcm/send/telefoon-1';

    /**
     * A subscription body as the browser gives it.
     *
     * @return array{endpoint: string, keys: array{p256dh: string, auth: string}, label: string}
     */
    private static function phone(string $endpoint = self::ENDPOINT): array
    {
        $keys = WebPushCrypto::newKeyPair();

        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => WebPushCrypto::base64UrlEncode($keys['public']), 'auth' => WebPushCrypto::base64UrlEncode(random_bytes(16))], 'label' => 'Android'];
    }

    public function test_the_routes_need_login_and_the_right(): void
    {
        $this->getJson('/api/push')->assertUnauthorized();
        $this->postJson('/api/push/subscriptions', self::phone())->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/push')->assertForbidden();
        $this->postJson('/api/push/subscriptions', self::phone())->assertForbidden();
        $this->putJson('/api/push/preferences', ['quiet' => true])->assertForbidden();
        $this->postJson('/api/push/test')->assertForbidden();
    }

    public function test_a_phone_is_registered_encrypted_and_moves_to_whoever_signs_in_on_it(): void
    {
        $first = User::factory()->admin()->create();
        $this->actingAs($first);
        $state = $this->getJson('/api/push')->assertOk()->assertJsonPath('on', true)->assertJsonPath('devices', 0)->assertJsonPath('quiet', false);
        $publicKey = $state->json('public_key');
        $this->assertIsString($publicKey);
        $key = WebPushCrypto::base64UrlDecode($publicKey);
        $this->assertIsString($key);
        $this->assertSame(65, strlen($key));
        // The same key pair the next time; the private key is stored encrypted.
        $this->getJson('/api/push')->assertJsonPath('public_key', $state->json('public_key'));

        $this->postJson('/api/push/subscriptions', ['endpoint' => 'https://evil.example.nl/push', 'keys' => self::phone()['keys']])
            ->assertUnprocessable()->assertJsonValidationErrors(['endpoint']);
        $this->postJson('/api/push/subscriptions', ['endpoint' => self::ENDPOINT, 'keys' => ['p256dh' => 'abc', 'auth' => 'abc']])
            ->assertUnprocessable()->assertJsonValidationErrors(['keys.p256dh']);
        $this->postJson('/api/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertUnprocessable()->assertJsonValidationErrors(['keys']);

        $phone = self::phone();
        $this->postJson('/api/push/subscriptions', $phone)->assertCreated()->assertJsonPath('devices', 1);
        $this->postJson('/api/push/subscriptions', $phone)->assertCreated()->assertJsonPath('devices', 1);
        $row = PushSubscription::query()->sole();
        $this->assertStringNotContainsString('fcm.googleapis.com', $row->endpoint);

        $second = User::factory()->admin()->create();
        $this->actingAs($second);
        // Knowing the address with other keys does not take over the phone.
        $this->postJson('/api/push/subscriptions', self::phone())->assertUnprocessable()->assertJsonValidationErrors(['endpoint']);
        $this->assertSame($first->id, PushSubscription::query()->sole()->user_id);
        // The same browser (same keys) signed in by someone else moves along.
        $this->postJson('/api/push/subscriptions', $phone)->assertCreated()->assertJsonPath('devices', 1);
        $this->assertSame($second->id, PushSubscription::query()->sole()->user_id);

        // Forgetting only works on an own phone.
        $this->actingAs($first);
        $this->deleteJson('/api/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertNoContent();
        $this->assertDatabaseCount('push_subscriptions', 1);
        $this->actingAs($second);
        $this->deleteJson('/api/push/subscriptions', ['endpoint' => self::ENDPOINT])->assertNoContent();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_ending_the_sessions_forgets_the_phones(): void
    {
        config(['session.driver' => 'database']);
        $this->withHeaders(['Referer' => 'http://localhost/', 'Origin' => 'http://localhost']);
        $admin = User::factory()->admin()->create();
        $user = User::factory()->admin()->create(['email' => 'monteur@example.nl']);
        $ways = [
            fn () => $this->actingAs($user)->postJson('/api/account/sessions/end-others')->assertOk(),
            fn () => app(UserAccess::class)->revoke($user),
            fn () => $this->assertSame(0, Artisan::call('auth:revoke-sessions', ['email' => 'monteur@example.nl'])),
        ];
        foreach ($ways as $way) {
            foreach ([[$user, self::ENDPOINT], [$admin, self::ENDPOINT.'-ander']] as [$owner, $endpoint]) {
                $this->actingAs($owner)->postJson('/api/push/subscriptions', self::phone($endpoint))->assertCreated();
            }
            $way();
            $this->assertSame([$admin->id], PushSubscription::query()->pluck('user_id')->all());
        }
    }

    public function test_the_user_switches_kinds_and_quiet_hours(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/push/preferences', ['topics' => ['iets' => true]])->assertUnprocessable();
        $this->putJson('/api/push/preferences', ['quiet' => 'misschien'])->assertUnprocessable();

        $this->putJson('/api/push/preferences', ['topics' => ['aandacht' => false], 'quiet' => true])->assertOk()
            ->assertJsonPath('quiet', true)
            ->assertJsonPath('topics.0.key', 'werkorders')->assertJsonPath('topics.0.on', true)
            ->assertJsonPath('topics.1.key', 'aandacht')->assertJsonPath('topics.1.on', false);
    }

    public function test_the_part_switched_off_closes_writing_and_stops_sending(): void
    {
        Queue::fake();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $this->postJson('/api/push/subscriptions', self::phone())->assertCreated();
        $this->putJson('/api/admin/modules', ['flags' => ['pwa-push' => false]])->assertOk();

        $this->getJson('/api/push')->assertOk()->assertJsonPath('on', false)->assertJsonPath('public_key', null)->assertJsonPath('topics.0.available', false);
        $this->postJson('/api/push/subscriptions', self::phone())->assertStatus(409)->assertJsonPath('code', 'module_off');
        $this->postJson('/api/push/test')->assertStatus(409);
        Queue::assertNothingPushed();
    }

    /** Melding: TAK-0470: no switch per kind any more; a kind follows the module it is about. */
    #[DataProvider('kindPerModule')]
    public function test_each_kind_follows_the_module_it_is_about(string $module, string $topic): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/modules', ['flags' => [$module => false]])->assertOk();

        $topics = $this->getJson('/api/push')->assertOk()->json('topics');
        $this->assertIsArray($topics);
        $this->assertSame(
            array_map(static fn (string $kind): bool => $kind !== $topic, ['werkorders' => 'werkorders', 'aandacht' => 'aandacht', 'meldingen' => 'meldingen', 'klantnotities' => 'klantnotities', 'aanvragen-nieuw' => 'aanvragen-nieuw', 'aanvragen' => 'aanvragen']),
            array_column($topics, 'available', 'key'),
        );
    }

    /** @return array<string, array{string, string}> */
    public static function kindPerModule(): array
    {
        return [
            'work orders' => ['werkorders', 'werkorders'],
            'attention' => ['voorraad', 'aandacht'],
            'service requests' => ['meldingen', 'meldingen'],
            'customer notes' => ['pwa-klantnotities', 'klantnotities'],
        ];
    }

    public function test_a_work_order_planned_for_someone_else_goes_to_their_phones_only(): void
    {
        Queue::fake();
        $planner = User::factory()->admin()->create();
        $installer = User::factory()->admin()->create();
        $this->actingAs($installer);
        $this->postJson('/api/push/subscriptions', self::phone())->assertCreated();
        $this->actingAs($planner);
        $this->postJson('/api/push/subscriptions', self::phone('https://fcm.googleapis.com/fcm/send/telefoon-2'))->assertCreated();

        $id = $this->postJson('/api/workorders', ['title' => 'Onderhoud tuin'])->assertCreated()->json('id');
        $this->assertIsString($id);
        Queue::assertNothingPushed();

        $this->postJson("/api/workorders/{$id}/schedule", ['planned_date' => '2026-12-21', 'start_time' => '08:00', 'assignee_id' => $installer->id])->assertOk();
        Queue::assertPushed(SendWebPush::class, 1);
        Queue::assertPushed(SendWebPush::class, fn (SendWebPush $job): bool => $job->userId === $installer->id
            && $job->message->url === '/werkbonnen/'.$id && $job->message->title === 'Werkorder voor jou ingepland'
            && str_contains($job->message->body, 'om 08:00'));

        // Same planning again: nothing new. Another time: moved.
        $this->postJson("/api/workorders/{$id}/schedule", ['planned_date' => '2026-12-21', 'start_time' => '08:00', 'assignee_id' => $installer->id])->assertOk();
        Queue::assertPushed(SendWebPush::class, 1);
        $this->postJson("/api/workorders/{$id}/schedule", ['planned_date' => '2026-12-22', 'start_time' => '09:00', 'assignee_id' => $installer->id])->assertOk();
        Queue::assertPushed(SendWebPush::class, fn (SendWebPush $job): bool => $job->message->title === 'Werkorder verzet');

        // Planning it for yourself sends nothing.
        $this->postJson("/api/workorders/{$id}/schedule", ['planned_date' => '2026-12-23', 'assignee_id' => $planner->id])->assertOk();
        Queue::assertPushed(SendWebPush::class, 2);

        // The user switched the kind off.
        $this->actingAs($installer);
        $this->putJson('/api/push/preferences', ['topics' => ['werkorders' => false]])->assertOk();
        $this->actingAs($planner);
        $this->postJson("/api/workorders/{$id}/schedule", ['planned_date' => '2026-12-24', 'assignee_id' => $installer->id])->assertOk();
        Queue::assertPushed(SendWebPush::class, 2);
    }

    public function test_quiet_hours_hold_the_notification_until_seven(): void
    {
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-21 22:30', 'Europe/Amsterdam'));
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->postJson('/api/push/subscriptions', self::phone())->assertCreated();
        $this->putJson('/api/push/preferences', ['quiet' => true])->assertOk();

        app(Push::class)->notify([$user->id], new PushMessage(PushTopic::Inquiries, 'Antwoord', 'Tekst', '/', 'x'));
        Queue::assertPushed(SendWebPush::class, function (SendWebPush $job): bool {
            $delay = $job->delay;

            return $delay instanceof \DateTimeInterface && CarbonImmutable::instance($delay)->setTimezone('Europe/Amsterdam')->format('Y-m-d H:i') === '2026-12-22 07:00';
        });

        // A test is asked for now, so it does not wait.
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 201)]);
        $this->postJson('/api/push/test')->assertOk()->assertExactJson(['phones' => 1, 'problems' => []]);
        Http::assertSentCount(1);
    }

    /** Melding: TAK-0666: the screen said "verstuurd" while the server could not reach the push service at all. */
    public function test_the_test_notification_says_why_it_did_not_arrive(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/push/test')->assertOk()->assertExactJson(['phones' => 0, 'problems' => []]);
        $this->postJson('/api/push/subscriptions', self::phone('https://db5p.notify.windows.com/w/?token=x'))->assertUnprocessable()->assertJsonValidationErrors(['endpoint' => 'Edge']);
        foreach (['een', 'twee'] as $name) {
            $this->postJson('/api/push/subscriptions', self::phone('https://web.push.apple.com/'.$name))->assertCreated();
        }
        $answers = [static fn () => throw new ConnectionException('adres web.push.apple.com/een'), Http::response('', 403), Http::response('', 503), Http::response('', 201), Http::response('', 410)];
        Http::fake(function () use (&$answers): mixed {
            $answer = array_shift($answers);

            return $answer instanceof \Closure ? $answer() : $answer;
        });

        // One that cannot be reached: the other phone of the same service is not tried.
        $first = $this->postJson('/api/push/test')->assertOk()->assertJsonPath('phones', 0)->assertJsonPath('problems', [PushOutcome::Unreachable->problem()]);
        $this->assertStringNotContainsString('push.apple.com', (string) $first->getContent());
        $this->postJson('/api/push/test')->assertJsonPath('phones', 0)->assertJsonPath('problems', [PushOutcome::Refused->problem(), PushOutcome::Busy->problem()]);
        $this->postJson('/api/push/test')->assertJsonPath('phones', 1)->assertJsonPath('problems', [PushOutcome::Gone->problem()]);
        $this->assertDatabaseCount('push_subscriptions', 1);
    }

    public function test_one_push_service_out_of_reach_does_not_hold_up_the_phones_of_another(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        foreach (['https://web.push.apple.com/een', 'https://fcm.googleapis.com/fcm/send/twee', 'https://web.push.apple.com/drie'] as $address) {
            $this->postJson('/api/push/subscriptions', self::phone($address))->assertCreated();
        }
        $tried = [];
        Http::fake(function (ClientRequest $request) use (&$tried): mixed {
            $tried[] = (string) parse_url($request->url(), PHP_URL_HOST);

            return str_contains($request->url(), 'apple') ? throw new ConnectionException('weg') : Http::response('', 201);
        });
        $this->postJson('/api/push/test')->assertExactJson(['phones' => 1, 'problems' => [PushOutcome::Unreachable->problem()]]);
        sort($tried);
        $this->assertSame(['fcm.googleapis.com', 'web.push.apple.com'], $tried);
    }

    public function test_the_job_encrypts_and_signs_and_forgets_a_phone_that_is_gone(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->postJson('/api/push/subscriptions', self::phone())->assertCreated();
        $row = PushSubscription::query()->sole();
        $message = new PushMessage(PushTopic::Test, 'Proef', 'Tekst', '/', 'proef');

        Http::fake(['fcm.googleapis.com/*' => Http::sequence()->push('', 201)->push('', 410)]);
        (new SendWebPush($row->id, $user->id, $message))->handle(app(Push::class), app(PushDevices::class), app(VapidKeys::class));
        Http::assertSent(function (ClientRequest $request): bool {
            return $request->url() === self::ENDPOINT
                && $request->hasHeader('Content-Encoding', 'aes128gcm')
                && preg_match('/^\["vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=[\w-]{87}"\]$/', (string) json_encode($request->header('Authorization'))) === 1
                && $request->hasHeader('TTL')
                && strlen($request->body()) > 86;
        });
        $this->assertNotNull(PushSubscription::query()->sole()->last_sent_at);

        (new SendWebPush($row->id, $user->id, $message))->handle(app(Push::class), app(PushDevices::class), app(VapidKeys::class));
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_a_busy_push_service_is_tried_again(): void
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);
        $this->postJson('/api/push/subscriptions', self::phone())->assertCreated();
        $row = PushSubscription::query()->sole();
        Http::fake(['fcm.googleapis.com/*' => Http::response('', 503)]);

        $this->expectException(\RuntimeException::class);
        (new SendWebPush($row->id, $user->id, new PushMessage(PushTopic::Test, 'Proef', 'Tekst', '/', 'proef')))
            ->handle(app(Push::class), app(PushDevices::class), app(VapidKeys::class));
    }

    /** Melding: TAK-0653. */
    public function test_nobody_gets_a_notification_before_the_mandatory_2fa_is_set_up(): void
    {
        $factory = User::factory()->withRights('mobiel.app', 'offertes.inzien');

        $this->assertTrue(app(Push::class)->available($factory->create(), PushTopic::Test));
        $this->assertFalse(app(Push::class)->available($factory->withoutTwoFactor()->create(), PushTopic::Test));
    }

    public function test_a_new_melding_goes_to_the_staff_who_handle_meldingen(): void
    {
        Queue::fake();
        $staff = User::factory()->admin()->create();
        $this->actingAs($staff);
        $this->postJson('/api/push/subscriptions', self::phone())->assertCreated();
        $planner = User::factory()->withRole('planner')->create();

        ServiceRequestCreated::dispatch('0193b1d0-0000-7000-8000-0000000000aa', 'M-2026-0004', 'Sproeier lekt', true);
        Queue::assertPushed(SendWebPush::class, fn (SendWebPush $job): bool => $job->userId === $staff->id && $job->message->title === 'Spoed: Nieuwe melding M-2026-0004');
        Queue::assertPushed(SendWebPush::class, 1);
        $this->assertNotSame($planner->id, $staff->id);

        $this->putJson('/api/admin/modules', ['flags' => ['meldingen' => false]])->assertOk();
        ServiceRequestCreated::dispatch('0193b1d0-0000-7000-8000-0000000000ab', 'M-2026-0005', 'Pomp', false);
        Queue::assertPushed(SendWebPush::class, 1);
    }
}
