<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Looks up the article of a stock route through the domain Articles; unknown in this organisation = 404.
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 */
final class StockArticle
{
    /**
     * @return ArticleBrief
     */
    public static function findOrFail(ArticleDirectory $articles, string $id): array
    {
        return $articles->find($id) ?? throw new NotFoundHttpException('Artikel niet gevonden.');
    }
}
