<?php

namespace App\Domains\WorkOrders;

use App\Domains\Articles\ArticleDirectory;

/**
 * The article behind a material line of a work order: by its id, else by its code (also an old number of the article).
 *
 * @phpstan-import-type ArticleBrief from ArticleDirectory
 */
final class WorkOrderArticles
{
    public function __construct(private readonly ArticleDirectory $articles) {}

    /**
     * Per line (same keys) its article, or null when it has none. Two queries, whatever the number of lines.
     *
     * @param  array<array-key, array{article_id: string|null, code: string}>  $lines
     * @return array<array-key, ArticleBrief|null>
     */
    public function of(array $lines): array
    {
        $ids = [];
        $codes = [];
        foreach ($lines as $line) {
            if ($line['article_id'] !== null) {
                $ids[] = $line['article_id'];
            } elseif (trim($line['code']) !== '') {
                $codes[] = trim($line['code']);
            }
        }
        $byId = $ids === [] ? [] : $this->articles->byIds(array_values(array_unique($ids)));
        $byCode = $codes === [] ? [] : $this->articles->byCodes(array_values(array_unique($codes)));

        return array_map(static fn (array $line): ?array => $line['article_id'] !== null
            ? ($byId[$line['article_id']] ?? null)
            : ($byCode[mb_strtoupper(trim($line['code']))] ?? null), $lines);
    }
}
