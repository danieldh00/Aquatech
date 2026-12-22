<?php

namespace Tests\Feature\Fundament;

use App\Domains\Backups\Jobs\SyncDriveJob;
use App\Domains\Invoices\Payments\Jobs\ReconcileInvoicePaymentsJob;
use App\Domains\Purchasing\Shipments\Transport\Go\Jobs\PollGoStatusJob;
use App\Domains\Webshop\Orders\Jobs\ExpireUnpaidOrdersJob;
use App\Domains\Webshop\Refunds\Jobs\ReconcileRefundsJob;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;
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

    /** Rounds that call an outside service go to the queue for long work, so they never hold up the scheduler (Melding: TAK-0337). */
    public function test_rounds_that_call_an_outside_service_are_queued(): void
    {
        config(['queue.long_connection' => 'database_long']);
        $rounds = [
            'webshop-onbetaald-vervallen' => ExpireUnpaidOrdersJob::class,
            'webshop-terugbetalingen-afstemmen' => ReconcileRefundsJob::class,
            'facturen-betalingen-afstemmen' => ReconcileInvoicePaymentsJob::class,
            'transport-go-status' => PollGoStatusJob::class,
            'backups-drive-kopie' => SyncDriveJob::class,
        ];
        $events = collect(app(Schedule::class)->events());
        Queue::fake();
        foreach ($rounds as $name => $job) {
            $event = $events->firstWhere('description', $name);
            $this->assertInstanceOf(CallbackEvent::class, $event, $name);
            $event->run($this->app);
            Queue::assertPushed($job, 1);
            $this->assertSame('database_long', (new $job)->connection, $name);
        }
        foreach (['visma:sync', 'inkoop:schepen-volgen'] as $command) {
            $event = $events->first(fn (Event $event): bool => str_contains((string) $event->command, $command));
            $this->assertInstanceOf(Event::class, $event, $command);
            $this->assertTrue($event->runInBackground, $command);
        }
    }
}
