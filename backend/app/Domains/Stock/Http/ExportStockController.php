<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/stock/export?q=&show=: the stock list as Excel with the same filters as the screen, all matching rows (not
 * one page), at most MAX_ROWS. The old application had this list with quantities, reserved, minimum and value.
 */
final class ExportStockController
{
    public const int MAX_ROWS = 20000;

    private const int CHUNK = 500;

    public const array HEADER = ['Artikelcode', 'Omschrijving', 'Eenheid', 'Locatie', 'Op voorraad', 'Gereserveerd', 'Beschikbaar', 'Minimum', 'Bestellen tot', 'Bijbestellen', 'Waarde', 'Gearchiveerd', 'Geteld aantal'];

    public function __invoke(ListStockRequest $request, ArticleDirectory $articles, StockDirectory $stock, StockLedger $ledger, CostLayers $layers, XlsxWriter $writer): Response
    {
        $onlyIds = match ($request->show()) {
            ListStockRequest::IN_STOCK => $stock->withStock(),
            ListStockRequest::BELOW_MINIMUM => $stock->belowMinimum(),
            ListStockRequest::SHORTAGE => $stock->shortage(),
            default => null,
        };
        $withArchived = $request->show() === ListStockRequest::ALL;

        $rows = [];
        $truncated = false;
        for ($page = 1; ; $page++) {
            $result = $articles->stockPage($request->search(), $onlyIds, $withArchived, $page, self::CHUNK);
            $ids = array_map(static fn (array $article): string => $article['id'], $result['data']);
            $levels = $ids === [] ? collect() : StockLevel::query()->select(['article_id', 'on_hand', 'min_qty', 'reorder_qty', 'location'])->whereIn('article_id', $ids)->get()->keyBy('article_id');
            $reserved = $ledger->reserved($ids);
            $values = $layers->valueByArticle($ids);
            foreach ($result['data'] as $article) {
                if (count($rows) >= self::MAX_ROWS) {
                    $truncated = true;
                    break 2;
                }
                $level = $levels->get($article['id']);
                $line = StockData::line($article, $level instanceof StockLevel ? $level : null, $reserved[$article['id']] ?? 0, $values[$article['id']] ?? null);
                $rows[] = [
                    $line['code'], $line['name'], $line['unit'], $line['location'],
                    Quantity::parse($line['on_hand']) / Quantity::SCALE, Quantity::parse($line['reserved']) / Quantity::SCALE, Quantity::parse($line['available']) / Quantity::SCALE,
                    Quantity::parse($line['min_qty']) / Quantity::SCALE, $line['reorder_qty'] === null ? '' : Quantity::parse($line['reorder_qty']) / Quantity::SCALE,
                    $line['below_minimum'] || $line['shortage'] ? 'ja' : '', $line['value_cents'] / 100, $line['archived'] ? 'ja' : '', '',
                ];
            }
            if ($page * self::CHUNK >= $result['total']) {
                break;
            }
        }
        if ($truncated) {
            $rows[] = ['Let op: alleen de eerste '.self::MAX_ROWS.' artikelen staan in dit bestand. Filter op een kleinere selectie.', ...array_fill(0, count(self::HEADER) - 1, null)];
        }

        return new Response($writer->build([['name' => 'Voorraad', 'header' => self::HEADER, 'rows' => $rows]]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="voorraad-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
