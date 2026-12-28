<?php

namespace App\Domains\Mail;

use Carbon\CarbonImmutable;

/**
 * A mail that reports on its record when the queue gives up on it. That is more than an hour after it was sent, so the
 * record can have a newer mail by then: that one decides, not the old failure (Melding: TAK-0527).
 */
trait KnowsWhenQueued
{
    /** The Unix time the mail was made; 0 for a mail queued before this field existed. */
    public int $queuedAt = 0;

    /** Whether the record was mailed again after this mail. The mail and its record are written in the same request. */
    private function mailedAgainSince(?CarbonImmutable $sentAt): bool
    {
        return $this->queuedAt > 0 && $sentAt !== null && $sentAt->getTimestamp() > $this->queuedAt + 30;
    }
}
