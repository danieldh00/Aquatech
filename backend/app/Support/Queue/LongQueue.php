<?php

namespace App\Support\Queue;

/**
 * The queue connection for long background work (Melding: TAK-0190): Drive copies and checks, AI lookups, Visma
 * rounds, and the scheduled rounds that ask Mollie or GO! (Melding: TAK-0337).
 * It has its own worker and a retry_after above the longest timeout, so a long job never runs twice and mail on the
 * normal connection never waits behind it.
 */
final class LongQueue
{
    /** Name of the connection for long work (`queue.long_connection`; `sync` where the normal queue is sync). */
    public static function connection(): string
    {
        return config()->string('queue.long_connection');
    }
}
