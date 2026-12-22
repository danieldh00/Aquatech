<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Team\SensitiveData;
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

    /** @var list<string> */
    public const array HEADER = ['Artikelcode', 'Omschrijving', 'Eenheid', 'Locatie', 'Op voorraad', 'Gereserveerd', 'Beschikbaar', 'Minimum', 'Bestellen tot', 'Bijbestellen', 'Waarde', 'Gearchiveerd', 'Geteld aantal'];

    public function __invoke(ListStockRequest $request, ArticleDirectory $articles, StockDirectory $stock, StockLedger $ledger, CostLayers $layers, XlsxWriter $writer): Response
    {
        $onlyIds = match ($request->show()) {
            ListStockRequest::IN_STOCK => $stock->withStock(),
            ListStockRequest::BELOW_MINIMUM => $stock->belowMinimum(),
            ListStockRequest::NO_SUPPLIER => $stock->belowMinimumWithoutSupplier(),
            ListStockRequest::SHORTAGE => $stock->shortage(),
            default => null,
        };
        $withArchived = $request->show() === ListStockRequest::ALL;

        /** @var list<list<bool|float|int|string|null>> $rows */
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
                $onHand = $level instanceof StockLevel ? Quantity::parse($level->on_hand) : 0;
                $minimum = $level instanceof StockLevel ? Quantity::parse($level->min_qty) : 0;
                $reorder = $level instanceof StockLevel && $level->reorder_qty !== null ? Quantity::parse($level->reorder_qty) / Quantity::SCALE : '';
                $held = $reserved[$article['id']] ?? 0;
                $available = $onHand - $held;
                $value = $values[$article['id']]['value_cents'] ?? 0;
                $rows[] = [
                    $article['code'], $article['name'], $article['unit'], $level instanceof StockLevel ? $level->location : '',
                    $onHand / Quantity::SCALE, $held / Quantity::SCALE, $available / Quantity::SCALE, $minimum / Quantity::SCALE, $reorder,
                    ($minimum > 0 && $available < $minimum) || $available < 0 ? 'ja' : '', $value / 100, $article['archived'] ? 'ja' : '', '',
                ];
            }
            if ($page * self::CHUNK >= $result['total']) {
                break;
            }
        }
        if ($truncated) {
            $rows[] = ['Let op: alleen de eerste '.self::MAX_ROWS.' artikelen staan in dit bestand. Filter op een kleinere selectie.', ...array_fill(0, count(self::HEADER) - 1, null)];
        }

        return new Response($writer->build(SensitiveData::sheets([['name' => 'Voorraad', 'header' => self::HEADER, 'rows' => $rows]], [SensitiveData::PURCHASE => ['Waarde']], $request->user())), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="voorraad-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
