<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockDirectory;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockOnDate;
use App\Domains\Team\SensitiveData;
use App\Support\Spreadsheet\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * GET /api/stock/export?q=&category=&show=: the stock list as Excel with the same filters as the screen, all matching rows (not
 * one page), at most MAX_ROWS. The old application had this list with quantities, reserved, minimum and value.
 * The last row is the total value of these rows (Melding: TAK-0678). With `date` it is the stock and its value at the end of that day (Melding: TAK-0543), for the year figures.
 */
final class ExportStockController
{
    public const int MAX_ROWS = 20000;

    private const int CHUNK = 500;

    private const array DATE_HEADER = ['Artikelcode', 'Omschrijving', 'Eenheid', 'Op voorraad', 'Waarde', 'Zonder prijs', 'Gearchiveerd'];

    /** @var list<string> */
    public const array HEADER = ['Artikelcode', 'Omschrijving', 'Eenheid', 'Locatie', 'Op voorraad', 'Gereserveerd', 'Beschikbaar', 'Minimum', 'Bestellen tot', 'Bijbestellen', 'Waarde', 'Gearchiveerd', 'Geteld aantal'];

    public function __invoke(ListStockRequest $request, ArticleDirectory $articles, StockDirectory $stock, StockLedger $ledger, CostLayers $layers, XlsxWriter $writer, StockOnDate $onDate): Response
    {
        if ($request->day() !== null) {
            return $this->atEndOf($request->day(), $request, $articles, $onDate, $writer);
        }
        $onlyIds = match ($request->show()) {
            ListStockRequest::IN_STOCK => $stock->withStock(),
            ListStockRequest::BELOW_MINIMUM => $stock->belowMinimum(),
            ListStockRequest::NO_SUPPLIER => $stock->belowMinimumWithoutSupplier(),
            ListStockRequest::SHORTAGE => $stock->shortage(),
            default => null,
        };
        $categoryIds = $request->categoryIds();
        $withArchived = $request->show() === ListStockRequest::ALL;

        /** @var list<list<bool|float|int|string|null>> $rows */
        $rows = [];
        $truncated = false;
        $sum = 0;
        for ($page = 1; ; $page++) {
            $result = $articles->stockPage($request->search(), $onlyIds, $withArchived, $page, self::CHUNK, $categoryIds);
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
                $sum += $value;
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
        } elseif ($rows !== []) {
            // No article code, so this file can still be used to read in counted quantities.
            $rows[] = [null, 'Totaal', ...array_fill(0, 8, null), $sum / 100, null, null];
        }

        return $this->file($writer, SensitiveData::sheets([['name' => 'Voorraad', 'header' => self::HEADER, 'rows' => $rows]], [SensitiveData::PURCHASE => ['Waarde']], $request->user()), now()->timezone('Europe/Amsterdam')->format('Y-m-d'));
    }

    private function atEndOf(CarbonImmutable $day, ListStockRequest $request, ArticleDirectory $articles, StockOnDate $onDate, XlsxWriter $writer): Response
    {
        $until = StockOnDate::endOf($day);
        $values = $onDate->values($until);
        $categoryIds = $request->categoryIds();
        $rows = [];
        $sum = 0;
        for ($page = 1; ; $page++) {
            $result = $articles->stockPage($request->search(), $onDate->withStock($until), true, $page, self::CHUNK, $categoryIds);
            $quantities = $onDate->quantities(array_column($result['data'], 'id'), $until);
            foreach ($result['data'] as $article) {
                $value = $values[$article['id']] ?? ['value_cents' => 0, 'unknown' => 0];
                $sum += $value['value_cents'];
                $rows[] = [
                    $article['code'], $article['name'], $article['unit'], ($quantities[$article['id']] ?? 0) / Quantity::SCALE,
                    $value['value_cents'] / 100, $value['unknown'] === 0 ? '' : $value['unknown'] / Quantity::SCALE, $article['archived'] ? 'ja' : '',
                ];
            }
            if ($page * self::CHUNK >= $result['total'] || count($rows) >= self::MAX_ROWS) {
                break;
            }
        }
        $rows[] = count($rows) < $result['total']
            ? ['Let op: alleen de eerste '.count($rows).' artikelen staan in dit bestand. Zoek op een kleinere selectie.', null, null, null, null, null, null]
            : ['Totaal', null, null, null, $sum / 100, null, null];

        return $this->file($writer, SensitiveData::sheets([['name' => 'Voorraad '.$day->format('d-m-Y'), 'header' => self::DATE_HEADER, 'rows' => $rows]], [SensitiveData::PURCHASE => ['Waarde']], $request->user()), $day->format('Y-m-d'));
    }

    /** @param  list<array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>}>  $sheets */
    private function file(XlsxWriter $writer, array $sheets, string $date): Response
    {
        return new Response($writer->build($sheets), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="voorraad-'.$date.'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
