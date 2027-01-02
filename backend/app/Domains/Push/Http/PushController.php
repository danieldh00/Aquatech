<?php

namespace App\Domains\Push\Http;

use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Push\Push;
use App\Domains\Push\PushDevices;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushOutcome;
use App\Domains\Push\PushPreferences;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\PushTopic;
use App\Domains\Push\VapidKeys;
use App\Domains\Settings\Modules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Push notifications in the mobile app (Melding: TAK-0146): the state for the screen Meldingen (public key, choices,
 * number of phones), registering and forgetting this phone, the choices, and a test notification to the own phones.
 */
final class PushController
{
    public function __construct(
        private readonly Push $push,
        private readonly PushDevices $devices,
        private readonly Modules $modules,
        private readonly VapidKeys $vapid,
    ) {}

    /** GET /api/push */
    public function show(Request $request): JsonResponse
    {
        return new JsonResponse($this->state($this->actor($request)), 200, ['Cache-Control' => 'no-store']);
    }

    /** POST /api/push/subscriptions */
    public function subscribe(PushSubscriptionRequest $request): JsonResponse
    {
        $user = $this->actor($request);
        $label = $request->input('label');
        $this->devices->register(
            $user,
            $request->string('endpoint')->toString(),
            $request->string('keys.p256dh')->toString(),
            $request->string('keys.auth')->toString(),
            is_string($label) ? $label : '',
        );

        return new JsonResponse(['devices' => $this->devices->count($user)], 201);
    }

    /** DELETE /api/push/subscriptions */
    public function unsubscribe(PushSubscriptionRequest $request): Response
    {
        $this->devices->remove($this->actor($request), $request->string('endpoint')->toString());

        return new Response('', 204);
    }

    /** PUT /api/push/preferences */
    public function preferences(PushPreferencesRequest $request): JsonResponse
    {
        $user = $this->actor($request);
        PushPreferences::update($user, $request->topics(), $request->quiet());

        return new JsonResponse($this->state($user));
    }

    /**
     * POST /api/push/test: a notification to the user's own phones, sent right away (also in quiet hours, because the user
     * asks for it now), so the screen can say what went wrong. After one phone whose push service cannot be reached the
     * other phones of that same service are left alone: each of those would wait seconds for the same answer.
     */
    public function test(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $message = new PushMessage(PushTopic::Test, 'Proefmelding', 'Pushmeldingen werken op deze telefoon.', '/', 'proef');
        $sent = 0;
        $problems = [];
        $unreachable = [];
        $phones = PushSubscription::query()->where('user_id', $user->id)->latest('updated_at')->limit(PushDevices::MAX_PER_USER)->get(['id', 'endpoint', 'p256dh', 'auth']);
        foreach ($phones as $phone) {
            $host = parse_url($this->devices->secretsOf($phone)['endpoint'] ?? '', PHP_URL_HOST);
            if (in_array($host, $unreachable, true)) {
                continue;
            }
            $outcome = (new SendWebPush($phone->id, $user->id, $message))->deliver($this->push, $this->devices, $this->vapid);
            $problem = $outcome->problem();
            $problem === null ? $sent++ : $problems[] = $problem;
            if ($outcome === PushOutcome::Unreachable) {
                $unreachable[] = $host;
            }
        }

        return new JsonResponse(['phones' => $sent, 'problems' => array_values(array_unique($problems))]);
    }

    /**
     * @return array{on: bool, public_key: string|null, quiet: bool, devices: int, topics: list<array{key: string, label: string, on: bool, available: bool}>}
     */
    private function state(User $user): array
    {
        $on = $this->modules->isOn('pwa-push');

        return [
            'on' => $on,
            'public_key' => $on ? $this->vapid->publicKey() : null,
            'quiet' => PushPreferences::quiet($user),
            'devices' => $this->devices->count($user),
            'topics' => array_map(fn (PushTopic $topic): array => [
                'key' => $topic->value,
                'label' => $topic->label(),
                'on' => PushPreferences::wants($user, $topic),
                'available' => $this->push->available($user, $topic),
            ], PushTopic::choices()),
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
