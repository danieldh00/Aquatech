<?php

namespace Tests\Feature\Fundament;

use App\Domains\Logboek\Listeners\LogFailedJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
use ReflectionClass;
use Tests\TestCase;

/**
 * Rules for every queued class (jobs, queued listeners, queued mail), Melding: TAK-0190:
 * - it sets `$tries` and `$timeout`;
 * - the timeout stays below retry_after of the connection it runs on, so a job is never handed out a second time while
 *   it still runs: long work (timeout above the normal retry_after) must run on the connection for long work
 *   (App\Support\Queue\LongQueue);
 * - a failed job always reaches the Logboek (LogFailedJob on JobFailed) and Bewaking (failed_jobs); a class adds its own
 *   failed() only when it leaves state behind that must be cleaned up.
 */
final class QueuedJobConventionsTest extends TestCase
{
    public function test_every_queued_class_sets_tries_and_a_timeout_below_retry_after(): void
    {
        $normal = config()->integer('queue.connections.database.retry_after');
        $long = config()->integer('queue.connections.database_long.retry_after');
        $checked = 0;
        foreach ($this->queuedClasses() as $class => $source) {
            $checked++;
            $defaults = (new ReflectionClass($class))->getDefaultProperties();
            $this->assertIsInt($defaults['tries'] ?? null, $class.' sets no $tries.');
            $timeout = $defaults['timeout'] ?? null;
            $this->assertIsInt($timeout, $class.' sets no $timeout.');
            $this->assertGreaterThan(0, $timeout, $class.' has no positive $timeout.');
            $onLong = str_contains($source, 'LongQueue::connection()');
            $this->assertLessThan($onLong ? $long : $normal, $timeout, $class.' runs longer than retry_after of its connection'.($onLong ? '' : '; put it on LongQueue').'.');
        }
        $this->assertGreaterThan(40, $checked);
    }

    public function test_long_connection_waits_longer_than_the_normal_one(): void
    {
        $this->assertSame('database', config('queue.connections.database_long.driver'));
        $this->assertSame('long', config('queue.connections.database_long.queue'));
        $this->assertGreaterThan(config()->integer('queue.connections.database.retry_after'), config()->integer('queue.connections.database_long.retry_after'));
    }

    public function test_a_failed_job_reaches_the_logboek(): void
    {
        Event::fake();
        Event::assertListening(JobFailed::class, LogFailedJob::class);
    }

    /**
     * Every class under app/ that implements ShouldQueue, with its source.
     *
     * @return array<class-string, string>
     */
    private function queuedClasses(): array
    {
        $root = dirname(__DIR__, 3).'/app/';
        $classes = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (! str_contains($source, 'ShouldQueue')) {
                continue;
            }
            $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root)));
            if (class_exists($class) && is_subclass_of($class, ShouldQueue::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $classes[$class] = $source;
            }
        }
        ksort($classes);

        return $classes;
    }
}
