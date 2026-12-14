<?php

namespace Tests\Feature\Domains\News;

use App\Domains\News\ReleaseNote;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** nieuws:versies-bijwerken reads a release notes file (JavaScript, like the old app writes it) with Node. */
final class ReleaseSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'releases').'.js';
        config(['news.releases_file' => $this->file]);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    public function test_reads_the_javascript_file_and_is_safe_to_run_twice(): void
    {
        $this->write("it's here", '1.77.8');

        $this->sync()->assertSuccessful();
        $this->sync()->assertSuccessful();

        $this->assertSame(2, ReleaseNote::query()->count());
        $note = ReleaseNote::query()->where('version', '1.77.8')->firstOrFail();
        $this->assertSame('2026-12-14', $note->released_on->toDateString());
        $this->assertSame(100_000_000 + 77 * 10_000 + 8, $note->ordering);
        // jsonb keeps keys in its own order, so compare the content only.
        $this->assertEquals([['text' => "it's here", 'for' => ['beheer']]], $note->items);
    }

    public function test_an_update_of_the_file_changes_the_stored_version(): void
    {
        $this->write('eerste tekst', '1.77.8');
        $this->sync()->assertSuccessful();
        $this->write('tweede tekst', '1.77.8');

        $this->sync()->assertSuccessful();

        $this->assertSame('tweede tekst', ReleaseNote::query()->where('version', '1.77.8')->firstOrFail()->items[0]['text']);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->write('tekst', '1.77.8');

        $this->sync(['--droog' => true])->assertSuccessful();

        $this->assertSame(0, ReleaseNote::query()->count());
    }

    public function test_a_wrong_entry_changes_nothing_and_fails(): void
    {
        file_put_contents($this->file, "const RELEASES = [{ version: '1.0.0', date: '2026-01-01', title: 'a', items: [] }, { version: 'x', date: '2026-01-01', title: 'b', items: [] }];\nmodule.exports = { RELEASES };");

        $this->sync()->assertFailed();

        $this->assertSame(0, ReleaseNote::query()->count());
    }

    public function test_a_missing_file_fails_without_a_crash(): void
    {
        config(['news.releases_file' => $this->file.'.bestaat-niet']);

        $this->sync()->assertFailed();
    }

    /**
     * @param  array<string, bool|string>  $options
     */
    private function sync(array $options = []): PendingCommand
    {
        $command = $this->artisan('nieuws:versies-bijwerken', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }

    private function write(string $text, string $version): void
    {
        $text = json_encode($text, JSON_THROW_ON_ERROR);
        file_put_contents($this->file, "const RELEASES = [\n  { version: '{$version}', date: '2026-12-14', title: 'Nieuw', items: [{ text: {$text}, for: ['beheer'] }] },\n  { version: '1.77.7', date: '2026-12-13', title: 'Oud', items: [] },\n];\nmodule.exports = { RELEASES };");
    }
}
