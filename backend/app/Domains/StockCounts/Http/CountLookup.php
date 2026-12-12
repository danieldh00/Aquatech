<?php

namespace App\Domains\StockCounts\Http;

use App\Domains\StockCounts\StockCount;
use App\Domains\StockCounts\StockCountLine;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Looks up a count and a line of that count within the organisation (global tenant scope); unknown = 404.
 */
final class CountLookup
{
    public static function count(string $id): StockCount
    {
        return StockCount::query()->find($id) ?? throw new NotFoundHttpException('Telling niet gevonden.');
    }

    public static function line(StockCount $count, string $id): StockCountLine
    {
        return $count->lines()->whereKey($id)->first() ?? throw new NotFoundHttpException('Telregel niet gevonden.');
    }
}
