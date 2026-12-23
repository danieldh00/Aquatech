<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * .github/scripts/eigen-wijzigingen.sh decides which files a pull request run has to check; too short a list skips tests
 * while the required checks turn green (Melding: TAK-0396). It is tested here because a change to that script always starts
 * the backend tests. A fake `gh` answers as GitHub does.
 */
final class OwnChangesScriptTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/own-changes-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        file_put_contents($this->folder.'/event.json', '{"action":"synchronize","before":"B","pull_request":{"number":7,"head":{"sha":"A"}}}');
        file_put_contents($this->folder.'/gh', <<<'SH'
            #!/usr/bin/env bash
            path="$2"; filter=.
            while [ $# -gt 0 ]; do [ "$1" != --jq ] || filter="$2"; shift; done
            case "$path" in
              */files) echo '[{"filename":"backend/a.php"},{"filename":"docs/a.md"}]' ;;
              */check-runs) echo '{"total_count":1,"check_runs":[{"name":"ci","status":"completed","conclusion":"'"$CONCLUSION"'"}]}' ;;
              */compare/B...A) echo "$COMPARE" ;;
            esac | jq -r "$filter"
            exit "${PIPESTATUS[1]}"
            SH);
        chmod($this->folder.'/gh', 0o755);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    public function test_a_push_with_only_documentation_on_a_green_head_skips(): void
    {
        $this->assertSame('', $this->files('{"status":"ahead","files":[{"filename":"docs/a.md"}]}'));
        $this->assertSame('frontend/b.ts', $this->files('{"status":"ahead","files":[{"filename":"frontend/b.ts"}]}'));
    }

    public function test_a_failed_head_or_a_force_push_checks_the_whole_pull_request(): void
    {
        $this->assertSame('backend/a.php', $this->files('{"status":"ahead","files":[]}', 'failure'));
        // Back to an earlier commit, and a rewritten branch: the comparison is empty or misses what was dropped.
        $this->assertSame('backend/a.php', $this->files('{"status":"behind","files":[]}'));
        $this->assertSame('backend/a.php', $this->files('{"status":"diverged","files":[{"filename":"docs/a.md"}]}'));
    }

    private function files(string $compare, string $conclusion = 'success'): string
    {
        $process = proc_open(['bash', dirname(__DIR__, 3).'/.github/scripts/eigen-wijzigingen.sh'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, [
            'PATH' => $this->folder.':'.getenv('PATH'), 'GITHUB_REPOSITORY' => 'o/r', 'GITHUB_EVENT_PATH' => $this->folder.'/event.json', 'COMPARE' => $compare, 'CONCLUSION' => $conclusion,
        ]);
        $this->assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $this->assertSame(0, proc_close($process));

        return trim($output);
    }
}
