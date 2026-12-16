<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * One bulk round that looks the specifications up for articles that have none and were never looked up (the old
 * "alles in één keer"). The jobs run on the queue worker, so closing the window does not stop it; the state lives in
 * the cache. It stops by itself when the AI is off, not set up, out of credit or at the daily ceiling.
 */
class SpecLookupRun
{
    /** At most this many articles in one round (the daily ceiling of the settings is lower by default). */
    public const int MAX_ARTICLES = 500;

    protected const string KEY_PREFIX = 'articles:spec-lookup-run:';

    /** A running round without progress for this many minutes counts as dead and may be replaced. */
    private const int STALE_MINUTES = 30;

    /**
     * The state of the current or last round, with how many articles are still waiting for a lookup.
     *
     * @return array{state: string, total: int, done: int, failed: int, added: int, reason: string|null, pending: int}
     */
    public function status(): array
    {
        $run = $this->run();

        return [
            'state' => $run === null ? 'idle' : ($run['state']),
            'total' => $run['total'] ?? 0,
            'done' => $run['done'] ?? 0,
            'failed' => $run['failed'] ?? 0,
            'added' => $run['added'] ?? 0,
            'reason' => $run['reason'] ?? null,
            'pending' => $this->candidates()->count(),
        ];
    }

    /**
     * Starts a round for the next `$limit` candidates and queues one job per article. Null when a round is running.
     *
     * @return list<string>|null the article ids that were queued
     */
    public function start(int $limit): ?array
    {
        /** @var array{ids: list<string>, run: string}|null $started */
        $started = Cache::lock($this->key().':lock', 5)->block(5, function () use ($limit): ?array {
            $current = $this->run();
            if ($current !== null && $current['state'] === 'running' && ! $this->isStale()) {
                return null;
            }
            $ids = $this->candidates()->orderBy('code')->limit(min(max($limit, 1), self::MAX_ARTICLES))->pluck('id')->map(fn (mixed $id): string => is_string($id) ? $id : '')->filter()->values()->all();
            $ids = array_values($ids);
            $id = (string) Str::uuid7();
            Cache::put($this->key(), ['id' => $id, 'state' => $ids === [] ? 'done' : 'running', 'total' => count($ids), 'done' => 0, 'failed' => 0, 'added' => 0, 'reason' => null], now()->addDays(2));
            Cache::put($this->key().':at', now()->getTimestamp(), now()->addDays(2));

            return ['ids' => $ids, 'run' => $id];
        });
        if ($started === null) {
            return null;
        }
        // Dispatched after the lock is released: a synchronous queue runs the jobs right here, and they take the lock.
        foreach ($started['ids'] as $articleId) {
            $this->dispatchJob($started['run'], $articleId);
        }

        return $started['ids'];
    }

    /** Stops the running round: the jobs that have not started skip their article. */
    public function stop(string $reason = 'stopped'): void
    {
        Cache::lock($this->key().':lock', 5)->block(5, function () use ($reason): void {
            $run = $this->run();
            if ($run !== null && $run['state'] === 'running') {
                Cache::put($this->key(), [...$run, 'state' => 'stopped', 'reason' => $reason], now()->addDays(2));
            }
        });
    }

    /** Whether the round with this id is still running (a job of an older or stopped round does nothing). */
    public function isRunning(string $runId): bool
    {
        $run = $this->run();

        return $run !== null && $run['id'] === $runId && $run['state'] === 'running';
    }

    /** Counts one finished article of the round; the round is done when all are. */
    public function finished(string $runId, bool $failed, int $added): void
    {
        Cache::lock($this->key().':lock', 5)->block(5, function () use ($runId, $failed, $added): void {
            $run = $this->run();
            if ($run === null || $run['id'] !== $runId) {
                return;
            }
            $run['done']++;
            $run['failed'] += $failed ? 1 : 0;
            $run['added'] += $added;
            if ($run['state'] === 'running' && $run['done'] >= $run['total']) {
                $run['state'] = 'done';
            }
            Cache::put($this->key(), $run, now()->addDays(2));
            Cache::put($this->key().':at', now()->getTimestamp(), now()->addDays(2));
        });
    }

    /** The cache key of this organisation's round; the queue worker resolves the same single organisation (ADR 0011). */
    private function key(): string
    {
        return static::KEY_PREFIX.app(Tenancy::class)->id();
    }

    /** Whether the running round has made no progress for `STALE_MINUTES` (its jobs died). */
    private function isStale(): bool
    {
        $at = Cache::get($this->key().':at');

        return ! is_int($at) || $at < now()->subMinutes(self::STALE_MINUTES)->getTimestamp();
    }

    /** Queues the job that looks one article up; the "Past bij" round overrides this. */
    protected function dispatchJob(string $runId, string $articleId): void
    {
        LookupArticleSpecsJob::dispatch($runId, $articleId);
    }

    /**
     * @return Builder<Article>
     */
    protected function candidates(): Builder
    {
        return Article::query()->whereNull('archived_at')->whereNull('group_id')->whereNull('specs_looked_up_at')->whereRaw("specifications = '[]'::jsonb");
    }

    /**
     * @return array{id: string, state: string, total: int, done: int, failed: int, added: int, reason: string|null}|null
     */
    private function run(): ?array
    {
        $run = Cache::get($this->key());

        return is_array($run) && is_string($run['id'] ?? null) && is_string($run['state'] ?? null) ? [
            'id' => $run['id'],
            'state' => $run['state'],
            'total' => is_int($run['total'] ?? null) ? $run['total'] : 0,
            'done' => is_int($run['done'] ?? null) ? $run['done'] : 0,
            'failed' => is_int($run['failed'] ?? null) ? $run['failed'] : 0,
            'added' => is_int($run['added'] ?? null) ? $run['added'] : 0,
            'reason' => is_string($run['reason'] ?? null) ? $run['reason'] : null,
        ] : null;
    }
}
