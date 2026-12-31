<?php

namespace App\Domains\Inquiries\Mail\Jobs;

use App\Domains\Inquiries\Mail\InquiryConversation;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * One round that takes in the mail of the aanvragen (ADR 0193). On the queue for long work, because of files. Unique: a
 * round that still waits or runs is not queued twice.
 */
final class ReadInquiryMailJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /** Seconds the unique lock holds at most, so a round that was killed does not block the next ones for long. */
    public int $uniqueFor = 900;

    public function __construct()
    {
        $this->onConnection(LongQueue::connection());
    }

    public function handle(InquiryConversation $conversation): void
    {
        $conversation->readAll();
    }
}
