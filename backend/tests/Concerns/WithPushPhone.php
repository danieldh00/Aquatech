<?php

namespace Tests\Concerns;

use App\Domains\Push\Jobs\SendWebPush;
use App\Domains\Push\PushDevices;
use App\Domains\Push\WebPushCrypto;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/** A phone that receives push notifications, and what was queued for it. */
trait WithPushPhone
{
    private function giveAPhone(User $user): void
    {
        app(PushDevices::class)->register(
            $user,
            'https://fcm.googleapis.com/fcm/send/'.$user->id,
            WebPushCrypto::base64UrlEncode(WebPushCrypto::newKeyPair()['public']),
            WebPushCrypto::base64UrlEncode(random_bytes(WebPushCrypto::AUTH_SECRET_BYTES)),
            'Android',
        );
    }

    /** @return list<array{string, string, string, string}> per notification: user, title, body, address */
    private function notifications(): array
    {
        $sent = [];
        foreach (Queue::pushed(SendWebPush::class) as $job) {
            assert($job instanceof SendWebPush);
            $sent[] = [$job->userId, $job->message->title, $job->message->body, $job->message->url];
        }

        return $sent;
    }
}
