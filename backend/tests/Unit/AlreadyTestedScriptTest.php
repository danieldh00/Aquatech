<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * .github/scripts/al-getest.sh decides whether a push to master or develop skips a job because the pull request already ran
 * it on the same content. A wrong yes leaves code untested, so every doubt has to run the job. A fake `gh` answers as GitHub does.
 */
final class AlreadyTestedScriptTest extends TestCase
{
    private const PULL = '[{"merged_at":"2026-01-01","merge_commit_sha":"PUSH","head":{"sha":"HEAD"}}]';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().'/already-tested-'.bin2hex(random_bytes(6));
        mkdir($this->folder);
        file_put_contents($this->folder.'/gh', <<<'SH'
            #!/usr/bin/env bash
            path="${2#repos/o/r/}"
            [ "$path" != "$BROKEN" ] || exit 1
            case "$path" in
              commits/PUSH) echo '{"commit":{"tree":{"sha":"TREE"}},"parents":[{"sha":"BASE"}]}' ;;
              compare/BASE...PUSH) echo "{\"files\":$FILES}" ;;
              commits/PUSH/pulls) echo "$PULLS" ;;
              commits/HEAD) echo "{\"commit\":{\"tree\":{\"sha\":\"$TREE\"}}}" ;;
              compare/BASE...HEAD) echo "{\"status\":\"$COMPARE\"}" ;;
              'commits/HEAD/check-runs?check_name=backend&filter=latest') echo "{\"check_runs\":$CHECKS}" ;;
            esac | jq -r "$4"
            SH);
        chmod($this->folder.'/gh', 0o755);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->folder.'/*') ?: []);
        rmdir($this->folder);
        parent::tearDown();
    }

    /** @param array<string, string> $answers */
    #[DataProvider('skips')]
    public function test_a_known_result_is_not_repeated(array $answers): void
    {
        $this->assertSame(0, $this->exitCode($answers));
    }

    /** @return array<string, array{array<string, string>}> */
    public static function skips(): array
    {
        return [
            'green on the pull request' => [[]],
            'not touched' => [['FILES' => self::files('frontend/a.ts'), 'CHECKS' => self::checks('skipped')]],
            'master back into develop' => [['FILES' => self::files('VERSION', 'CHANGELOG.md', 'changes/a.md', 'backend/resources/releases/releases.js'), 'PULLS' => '[]']],
        ];
    }

    /** @param array<string, string> $answers */
    #[DataProvider('runs')]
    public function test_any_doubt_runs_the_job(array $answers): void
    {
        $this->assertSame(1, $this->exitCode($answers));
    }

    /** @return array<string, array{array<string, string>}> */
    public static function runs(): array
    {
        $cases = [
            'touched but skipped on the last push' => [['CHECKS' => self::checks('skipped')]],
            'failed' => [['CHECKS' => self::checks('failure')]],
            'one green and one still running' => [['CHECKS' => '[{"app":{"slug":"github-actions"},"conclusion":"success"},{"app":{"slug":"github-actions"},"conclusion":null}]']],
            'no result' => [['CHECKS' => '[]']],
            'a check of another app' => [['CHECKS' => '[{"app":{"slug":"other"},"conclusion":"success"}]']],
            'the merge differs from the head' => [['TREE' => 'OTHER']],
            'the head was behind its base' => [['COMPARE' => 'diverged']],
            'no pull request' => [['PULLS' => '[]']],
            'a pull request that only contains the commit' => [['PULLS' => str_replace('PUSH', 'OTHER', self::PULL)]],
            'several commits in one push' => [['BEFORE' => 'EARLIER']],
            'release files together with code' => [['FILES' => self::files('VERSION', 'backend/a.php'), 'PULLS' => '[]']],
            'moved out of the folder' => [['FILES' => '[{"filename":"docs/a.php","previous_filename":"backend/a.php"}]', 'CHECKS' => self::checks('skipped')]],
            'the scope scripts' => [['FILES' => self::files('.github/scripts/al-getest.sh'), 'CHECKS' => self::checks('skipped')]],
            'a file list that may be cut off' => [['FILES' => self::files(...array_fill(0, 300, 'docs/a.md')), 'CHECKS' => self::checks('skipped')]],
        ];
        foreach (['commits/PUSH', 'compare/BASE...PUSH', 'commits/PUSH/pulls', 'commits/HEAD', 'compare/BASE...HEAD', 'commits/HEAD/check-runs?check_name=backend&filter=latest'] as $path) {
            $cases['API error on '.$path] = [['BROKEN' => $path]];
        }

        return $cases;
    }

    private static function files(string ...$names): string
    {
        return json_encode(array_map(static fn (string $name): array => ['filename' => $name], $names), JSON_THROW_ON_ERROR);
    }

    private static function checks(string $conclusion): string
    {
        return '[{"app":{"slug":"github-actions"},"conclusion":"'.$conclusion.'"}]';
    }

    /** @param array<string, string> $answers */
    private function exitCode(array $answers): int
    {
        file_put_contents($this->folder.'/event.json', '{"before":"'.($answers['BEFORE'] ?? 'BASE').'"}');
        $process = proc_open(['bash', dirname(__DIR__, 3).'/.github/scripts/al-getest.sh', 'backend', '^backend/'], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $answers + [
            'PATH' => $this->folder.':'.getenv('PATH'), 'GITHUB_REPOSITORY' => 'o/r', 'GITHUB_SHA' => 'PUSH', 'GITHUB_EVENT_PATH' => $this->folder.'/event.json',
            'FILES' => self::files('backend/a.php'), 'PULLS' => self::PULL, 'TREE' => 'TREE', 'COMPARE' => 'ahead', 'CHECKS' => self::checks('success'), 'BROKEN' => '',
        ]);
        $this->assertIsResource($process);

        return proc_close($process);
    }
}
