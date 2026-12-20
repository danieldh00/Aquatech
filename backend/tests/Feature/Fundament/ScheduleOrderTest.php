<?php

namespace Tests\Feature\Fundament;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * The scheduler runs the due rounds of one minute one after the other, in the order of routes/console.php. Bewaking
 * (checks and heartbeat) must come first, so a slow round never delays it (Melding: TAK-0311, audit T-07).
 */
final class ScheduleOrderTest extends TestCase
{
    public function test_bewaking_is_the_first_scheduled_round(): void
    {
        $events = app(Schedule::class)->events();

        $this->assertNotEmpty($events);
        $first = $events[0];
        $this->assertInstanceOf(Event::class, $first);
        $this->assertSame('bewaking', $first->description);
        $this->assertSame('*/5 * * * *', $first->expression);
    }
}
