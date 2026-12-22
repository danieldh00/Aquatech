<?php

namespace Tests\Feature\Support;

use App\Support\ApiToken\ExpiredCacheFiles;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Expired rate-limit files of the health and pull API are removed (Melding: TAK-0335, audit S-05): Laravel leaves them
 * on disk until the same key is read again.
 */
final class ExpiredCacheFilesTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/expired-cache-test-'.bin2hex(random_bytes(4));
        File::ensureDirectoryExists($this->directory);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->directory);
        parent::tearDown();
    }

    public function test_expired_limiter_files_go_and_live_ones_stay(): void
    {
        $store = new Repository(new FileStore(app('files'), $this->directory));
        $limiter = new RateLimiter($store);
        foreach (range(1, 5) as $client) {
            $limiter->hit('refused:'.$client, 60);
        }
        $store->forever('blijft', 'altijd');
        file_put_contents($this->directory.'/.gitignore', "*\n");
        $this->assertCount(11, File::allFiles($this->directory), 'a counter and a timer per client, plus the lasting key');

        $this->assertSame(0, (new ExpiredCacheFiles($this->directory))->prune(), 'nothing has expired yet');
        $this->travel(2)->minutes();
        $limiter->hit('refused:nieuw', 60);
        $this->assertSame(10, (new ExpiredCacheFiles($this->directory))->prune());

        $this->assertSame(1, $limiter->attempts('refused:nieuw'));
        $this->assertSame('altijd', $store->get('blijft'));
        $this->assertFileExists($this->directory.'/.gitignore');
    }

    public function test_only_directories_that_have_been_empty_for_an_hour_go(): void
    {
        File::ensureDirectoryExists($this->directory.'/aa/bb');
        File::ensureDirectoryExists($this->directory.'/cc/dd');
        touch($this->directory.'/aa/bb', time() - 7200);

        $this->assertSame(0, (new ExpiredCacheFiles($this->directory))->prune());
        $this->assertDirectoryDoesNotExist($this->directory.'/aa/bb');
        $this->assertDirectoryExists($this->directory.'/cc/dd');
        $this->assertSame(0, (new ExpiredCacheFiles($this->directory.'/bestaat-niet'))->prune());
    }

    public function test_the_clean_up_is_scheduled(): void
    {
        $names = array_map(static fn (Event $event): string => (string) $event->description, app(Schedule::class)->events());
        $this->assertContains('cachebestanden-opruimen', $names);
    }
}
