<?php

namespace App\Domains\Push\Jobs;

use App\Domains\Push\Push;
use App\Domains\Push\PushDevices;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushOutcome;
use App\Domains\Push\PushSubscription;
use App\Domains\Push\VapidKeys;
use App\Domains\Push\WebPushCrypto;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Sends one push notification to one phone (Melding: TAK-0146): checks again that the user may still get it (rights,
 * modules and choices can change while a job waits for the end of the quiet hours), encrypts the message for the phone
 * (RFC 8291) and posts it to the phone's push service with a VAPID header. A phone the push service no longer knows
 * (404/410) is forgotten; a busy push service (429, 5xx) gets another try. Encrypted in the queue: the text may name a
 * customer.
 */
final class SendWebPush implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** How long the push service keeps the message for a phone that is off (seconds). */
    private const int TIME_TO_LIVE = 86400;

    public function __construct(
        public readonly string $subscriptionId,
        public readonly string $userId,
        public readonly PushMessage $message,
    ) {}

    public function handle(Push $push, PushDevices $devices, VapidKeys $vapid): void
    {
        $outcome = $this->deliver($push, $devices, $vapid);
        if ($outcome === PushOutcome::Unreachable || $outcome === PushOutcome::Busy) {
            // Without the phone's address: it never goes in the log or failed_jobs.
            throw new RuntimeException($outcome === PushOutcome::Busy ? 'Push service busy; retried later.' : 'Pushdienst niet bereikbaar.');
        }
    }

    /** Sends it now and tells how it went; the test notification shows that to the user (Melding: TAK-0666). */
    public function deliver(Push $push, PushDevices $devices, VapidKeys $vapid): PushOutcome
    {
        $row = PushSubscription::query()->whereKey($this->subscriptionId)->where('user_id', $this->userId)
            ->first(['id', 'user_id', 'endpoint', 'p256dh', 'auth']);
        $user = User::query()->with('role')->whereKey($this->userId)->first(['id', 'tenant_id', 'role_id', 'right_changes', 'disabled_at', 'two_factor_confirmed_at', 'preferences']);
        if ($row === null || $user === null || ! $push->allowed($user, $this->message->topic)) {
            return PushOutcome::NotAllowed;
        }
        $secrets = $devices->secretsOf($row);
        if ($secrets === null) {
            $row->delete();

            return PushOutcome::Gone;
        }
        $body = WebPushCrypto::encrypt($this->message->payload(), $secrets['p256dh'], $secrets['auth']);
        try {
            $response = $this->post($secrets['endpoint'], $vapid->authorization($secrets['endpoint']), $body);
        } catch (ConnectionException) {
            return PushOutcome::Unreachable;
        }

        $status = $response->status();
        if ($status >= 200 && $status < 300) {
            PushSubscription::query()->whereKey($row->id)->update(['last_sent_at' => CarbonImmutable::now()]);

            return PushOutcome::Sent;
        }
        if (in_array($status, [404, 410], true)) {
            // The phone unsubscribed or the subscription expired: the push service will never deliver again.
            $row->delete();

            return PushOutcome::Gone;
        }
        if ($status === 429 || $status >= 500) {
            return PushOutcome::Busy;
        }
        // 400, 401, 403, 413: a refusal another try does not fix. Only the status goes in the log, never the address.
        Log::warning('Push notification refused by the push service.', ['status' => $status, 'subscription' => $row->id]);

        return PushOutcome::Refused;
    }

    /** Posts the encrypted message to the push service; redirects are never followed. */
    private function post(string $endpoint, string $authorization, string $body): Response
    {
        return Http::withoutRedirecting()->timeout(10)->connectTimeout(5)
            ->withHeaders([
                'Authorization' => $authorization,
                'Content-Encoding' => 'aes128gcm',
                'TTL' => (string) self::TIME_TO_LIVE,
                'Urgency' => 'normal',
            ])
            ->withBody($body, 'application/octet-stream')
            ->post($endpoint);
    }
}
