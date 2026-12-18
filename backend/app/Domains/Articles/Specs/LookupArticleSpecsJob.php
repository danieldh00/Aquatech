<?php

namespace App\Domains\Articles\Specs;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Support\Queue\LongQueue;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Looks the specifications of one article up as part of a bulk round (SpecLookupRun). No retries: a failed article
 * stays without a lookup mark and comes back in the next round. An error that will hit every article (AI off, no
 * key, no credit, daily ceiling) stops the whole round.
 */
final class LookupArticleSpecsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public readonly string $runId, public readonly string $articleId)
    {
        // Long work: own worker, so mail never waits behind a round of AI lookups (Melding: TAK-0190).
        $this->onConnection(LongQueue::connection());
    }

    public function handle(SpecLookupRun $run, ArticleSpecResearch $research): void
    {
        if (! $run->isRunning($this->runId)) {
            return;
        }
        $article = Article::query()->find($this->articleId);
        if ($article === null || $article->archived_at !== null || $article->group_id !== null) {
            $run->finished($this->runId, true, 0);

            return;
        }
        try {
            $result = $research->lookup($article, bulk: true);
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['disabled', 'not_configured', 'daily_limit', 'auth', 'no_credit'], true)) {
                $run->stop($error->errorCode);
            }
            $run->finished($this->runId, true, 0);

            return;
        } catch (\Throwable $error) {
            report($error);
            Article::query()->whereKey($this->articleId)->update(['specs_looked_up_at' => now()]);
            $run->finished($this->runId, true, 0);

            return;
        }
        $run->finished($this->runId, false, count($result['added']));
    }

    /** A job that died (timeout, worker kill) still counts, so the round can finish. */
    public function failed(\Throwable $error): void
    {
        app(SpecLookupRun::class)->finished($this->runId, true, 0);
    }
}
