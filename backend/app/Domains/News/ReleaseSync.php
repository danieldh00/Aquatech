<?php

namespace App\Domains\News;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps the table `release_notes` equal to the release notes file of the old app. Node reads the file (it is
 * JavaScript, not JSON); every entry is checked before anything is written, so a broken file changes nothing.
 * Idempotent: a version is inserted or updated, never duplicated; a version that left the file stays.
 */
final class ReleaseSync
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @return array{versions: int, new: int, updated: int}
     *
     * @throws RuntimeException when the file is missing, cannot be read or holds a wrong entry
     */
    public function run(bool $dryRun = false): array
    {
        $entries = $this->read(Config::string('news.releases_file'));
        $tenantId = $this->tenancy->id();
        $existing = [];
        foreach (ReleaseNote::query()->pluck('version') as $version) {
            if (is_string($version)) {
                $existing[$version] = true;
            }
        }
        $counts = ['versions' => count($entries), 'new' => 0, 'updated' => 0];
        $rows = [];
        foreach ($entries as $entry) {
            $counts[isset($existing[$entry['version']]) ? 'updated' : 'new']++;
            $rows[] = [
                'id' => (string) Str::uuid7(),
                'tenant_id' => $tenantId,
                'version' => $entry['version'],
                'ordering' => ReleaseNotes::ordering($entry['version']),
                'released_on' => $entry['date'],
                'title' => $entry['title'],
                'items' => json_encode($entry['items'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        if ($dryRun || $rows === []) {
            return $counts;
        }
        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 200) as $chunk) {
                DB::table('release_notes')->upsert($chunk, ['tenant_id', 'version'], ['ordering', 'released_on', 'title', 'items', 'updated_at']);
            }
        });

        return $counts;
    }

    /**
     * @return list<array{version: string, date: string, title: string, items: list<array{text: string, for?: list<string>}>}>
     */
    private function read(string $file): array
    {
        if (! is_file($file) || ! is_readable($file)) {
            throw new RuntimeException('Bestand met releasenotes niet gevonden.');
        }
        $result = Process::timeout(Config::integer('news.timeout'))
            ->env(['NODE_OPTIONS' => '--max-old-space-size=128'])
            ->run([Config::string('planner.node'), '-e', 'process.stdout.write(JSON.stringify(require(process.argv[1]).RELEASES))', $file]);
        $list = json_decode($result->output(), true);
        if (! $result->successful() || ! is_array($list)) {
            throw new RuntimeException('Releasenotes konden niet gelezen worden.');
        }

        $entries = [];
        foreach ($list as $position => $raw) {
            $entries[] = $this->clean($raw, $position);
        }

        return $entries;
    }

    /**
     * @return array{version: string, date: string, title: string, items: list<array{text: string, for?: list<string>}>}
     */
    private function clean(mixed $raw, int|string $position): array
    {
        if (! is_array($raw) || ! is_string($raw['version'] ?? null) || preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/', $raw['version']) !== 1
            || ! is_string($raw['date'] ?? null) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw['date']) !== 1
            || ! is_string($raw['title'] ?? null) || ! is_array($raw['items'] ?? null)) {
            throw new RuntimeException("Releasenotes: onjuiste regel op plaats {$position}.");
        }
        $items = [];
        foreach ($raw['items'] as $item) {
            if (! is_array($item) || ! is_string($item['text'] ?? null) || trim($item['text']) === '') {
                throw new RuntimeException("Releasenotes: onjuist punt in versie {$raw['version']}.");
            }
            $entry = ['text' => $item['text']];
            if (isset($item['for'])) {
                if (! is_array($item['for']) || array_filter($item['for'], static fn (mixed $right): bool => ! is_string($right)) !== []) {
                    throw new RuntimeException("Releasenotes: onjuiste rechten in versie {$raw['version']}.");
                }
                $rights = [];
                foreach ($item['for'] as $right) {
                    if (is_string($right)) {
                        $rights[] = $right;
                    }
                }
                $entry['for'] = $rights;
            }
            $items[] = $entry;
        }

        return ['version' => $raw['version'], 'date' => $raw['date'], 'title' => mb_substr($raw['title'], 0, 255), 'items' => $items];
    }
}
