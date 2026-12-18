<?php

namespace App\Domains\Purchasing\Shipments\Ais;

use Illuminate\Container\Attributes\Bind;

/**
 * A source of AIS messages (aisstream.io). The real one is a websocket; tests use a fake that replays messages.
 */
#[Bind(WebSocketAisFeed::class)]
interface AisFeed
{
    /**
     * Listens for ship static data until `$onMessage` returns true or `$seconds` have passed. Returns an error text
     * (for example a refused key) or null when the listening ended normally.
     *
     * @param  list<string>  $mmsis  only these ships; empty = every ship (all of the world)
     * @param  callable(array<string, mixed>): bool  $onMessage  gets each decoded message and returns whether to stop
     */
    public function listen(string $apiKey, array $mmsis, int $seconds, callable $onMessage): ?string;
}
