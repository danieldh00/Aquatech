<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\StockCounts\CountConflict;
use App\Domains\StockCounts\CountText;
use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCounts;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/stock-counts/{count}/blind-lines?location=: the lines of one location to count blind. Only for a running
 * count; never an expected quantity or a price (packagings only with name and factor).
 */
final class BlindLinesController
{
    public function __invoke(BlindLinesRequest $request, string $count, StockCounts $counts, ArticleDirectory $articles): JsonResponse
    {
        $found = CountLookup::count($count);
        if ($found->status !== StockCount::COUNTING) {
            throw new CountConflict(CountText::get('not_running'), 'closed');
        }
        $rows = $found->lines()->where('location', $request->location())->orderBy('code')->get();

        $computed = $counts->compute($found, $rows);
        // A counter may count in packagings (boxes of 12): only name and factor go out, never a price.
        $packagings = [];
        foreach ($articles->packagings(array_map(static fn (array $line): string => $line['article_id'], $computed)) as $packaging) {
            $packagings[$packaging['article_id']][] = ['name' => $packaging['name'], 'factor' => $packaging['factor']];
        }

        return new JsonResponse(['data' => array_map(static fn (array $line): array => [...CountData::blindLine($line), 'packagings' => $packagings[$line['article_id']] ?? []], $computed)]);
    }
}
