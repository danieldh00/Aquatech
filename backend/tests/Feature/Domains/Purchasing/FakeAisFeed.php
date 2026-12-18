<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Ais\AisFeed;

/** An AIS feed that replays given messages and remembers which ships were asked for in each round. */
final class FakeAisFeed implements AisFeed
{
    /** @var list<list<string>> */
    public array $asked = [];

    /** @param list<array<string, mixed>> $messages */
    public function __construct(private readonly array $messages, private readonly ?string $error) {}

    public function listen(string $apiKey, array $mmsis, int $seconds, callable $onMessage): ?string
    {
        $this->asked[] = $mmsis;
        foreach ($this->messages as $message) {
            if ($onMessage($message)) {
                break;
            }
        }

        return $this->error;
    }
}
