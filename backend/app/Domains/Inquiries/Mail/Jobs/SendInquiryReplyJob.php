<?php

namespace App\Domains\Inquiries\Mail\Jobs;

use App\Domains\Inquiries\InquiryMessage;
use App\Domains\Inquiries\Mail\InquiryConversation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use RuntimeException;
use Throwable;

/** Sends one reply to a customer (ADR 0193). A reply that keeps failing says so on the aanvraag, with a button to try again. */
final class SendInquiryReplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    /** Below retry_after of the connection, so no second worker starts while this one runs. */
    public int $timeout = 80;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    public function __construct(public readonly string $messageId) {}

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->messageId))->releaseAfter(30)->expireAfter(120)];
    }

    public function handle(InquiryConversation $conversation): void
    {
        $message = InquiryMessage::query()->whereKey($this->messageId)->where('status', InquiryMessage::WAITING)->first();
        if ($message !== null) {
            $conversation->send($message);
        }
    }

    public function failed(?Throwable $error): void
    {
        InquiryMessage::query()->whereKey($this->messageId)->where('status', InquiryMessage::WAITING)->update([
            'status' => InquiryMessage::FAILED,
            'error' => $error !== null && $error::class === RuntimeException::class ? mb_substr($error->getMessage(), 0, 255) : 'Microsoft was niet bereikbaar.',
        ]);
    }
}
