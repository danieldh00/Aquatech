<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\ArticleDirectory;

/**
 * Whether an article belongs to the webshop catalogue (ADR 0060): a published, orderable article, or an article group
 * with at least one published sub-item. Pictures and PDFs for the shop only go out for these.
 */
final class ShopVisibility
{
    public function __construct(private readonly ArticleDirectory $articles, private readonly ShopPricer $pricer) {}

    public function visible(string $articleId): bool
    {
        if ($this->pricer->published($this->articles->orderable(ids: [$articleId])) !== []) {
            return true;
        }
        if ($this->articles->groups([$articleId]) === []) {
            return false;
        }

        return $this->pricer->published($this->articles->orderable(groupIds: [$articleId])) !== [];
    }
}
