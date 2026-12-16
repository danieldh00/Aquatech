<?php

namespace App\Domains\Articles\Related;

use App\Domains\Articles\Article;
use App\Domains\Articles\Specs\SpecLookupRun;
use Illuminate\Database\Eloquent\Builder;

/**
 * One AI round that looks up the "Past bij" links for articles that have none and were never looked up. Same
 * mechanics as the specification round (jobs on the queue worker, state in the cache, so closing the window does not
 * stop it and a restart of the container carries on with the queued jobs); only the candidates and the job differ.
 */
final class RelatedLookupRun extends SpecLookupRun
{
    protected const string KEY_PREFIX = 'articles:related-lookup-run:';

    protected function dispatchJob(string $runId, string $articleId): void
    {
        LookupRelatedJob::dispatch($runId, $articleId);
    }

    /**
     * @return Builder<Article>
     */
    protected function candidates(): Builder
    {
        return Article::query()->whereNull('archived_at')->whereNull('group_id')->whereNull('related_looked_up_at')->whereDoesntHave('related');
    }
}
