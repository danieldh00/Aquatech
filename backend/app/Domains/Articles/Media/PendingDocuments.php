<?php

namespace App\Domains\Articles\Media;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditLog;
use Throwable;

/**
 * Makes the PDFs visible in the webshop that were there before that became the default (Melding: TAK-0644). Each one is
 * checked and rebuilt like a PDF that someone switches on by hand; one that does not pass stays hidden with the reason.
 * The audit log names every PDF with its article, under `articles.document_published` and `articles.document_kept_hidden`.
 */
final class PendingDocuments
{
    /** A round starts no new PDF after this many seconds; the next round goes on. */
    private const int SECONDS = 40;

    public function __construct(private readonly ArticleMedia $media, private readonly AuditLog $audit) {}

    /** @return int how many PDFs became visible */
    public function publish(): int
    {
        $until = microtime(true) + self::SECONDS;
        $published = 0;
        while (microtime(true) < $until && ($document = $this->claim()) !== null) {
            try {
                $problem = $this->media->setPublic($document, true, claimed: true);
            } catch (Throwable $error) {
                report($error);
                $problem = ArticleMedia::NOT_FINISHED;
            }
            if ($problem === ArticleMedia::CHOSEN_BY_HAND) {
                // That choice has its own line in the audit log.
                continue;
            }
            $published += $problem === null ? 1 : 0;
            $this->audit->record($problem === null ? 'articles.document_published' : 'articles.document_kept_hidden', null, [
                'article' => Article::query()->whereKey($document->article_id)->first(['id', 'code'])?->code,
                'file' => $document->name,
                ...($problem === null ? [] : ['reason' => $problem]),
            ]);
        }

        return $published;
    }

    /**
     * Takes the next PDF off the list before the work starts, so a file that breaks the process never comes back, and
     * nobody who switched it off meanwhile is overruled.
     */
    private function claim(): ?ArticleDocument
    {
        while (($document = ArticleDocument::query()->where('publish_pending', true)->orderBy('id')->first(ArticleDocument::DESCRIPTION)) !== null) {
            $claimed = ArticleDocument::query()->whereKey($document->id)->where('publish_pending', true)
                ->update(['publish_pending' => false, 'public_problem' => ArticleMedia::NOT_FINISHED]);
            if ($claimed === 1) {
                return $document;
            }
        }

        return null;
    }
}
