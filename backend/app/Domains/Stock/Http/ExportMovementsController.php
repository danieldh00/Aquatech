<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockMovement;
use App\Support\Spreadsheet\XlsxWriter;
use Illuminate\Http\Response;

/**
 * GET /api/stock/movements/export: the movement log as Excel with the same filters as the list (article, kind, period),
 * newest first, at most MAX_ROWS rows (a second sheet line says so when the period holds more).
 */
final class ExportMovementsController
{
    public const int MAX_ROWS = 20000;

    private const array HEADER = ['Moment', 'Code', 'Omschrijving', 'Soort', 'Aantal', 'Eenheid', 'Stand na boeking', 'Bron', 'Opmerking', 'Door'];

    public function __invoke(ListMovementsRequest $request, ArticleDirectory $articles, XlsxWriter $writer): Response
    {
        $query = StockMovement::query()->select(['id', 'article_id', 'kind', 'quantity', 'balance', 'source', 'note', 'user_name', 'created_at']);
        $movements = $request->filter($query)->orderByDesc('created_at')->orderByDesc('id')->limit(self::MAX_ROWS + 1)->get();
        $truncated = $movements->count() > self::MAX_ROWS;
        $movements = $movements->take(self::MAX_ROWS);
        $found = $articles->byIds(array_values(array_unique($movements->map(static fn (StockMovement $movement): string => $movement->article_id)->all())));

        $rows = [];
        foreach ($movements as $movement) {
            $article = $found[$movement->article_id] ?? null;
            $rows[] = [
                $movement->created_at->timezone('Europe/Amsterdam')->format('Y-m-d H:i'),
                $article['code'] ?? null, $article['name'] ?? null, $movement->kind,
                Quantity::parse($movement->quantity) / Quantity::SCALE, $article['unit'] ?? null,
                Quantity::parse($movement->balance) / Quantity::SCALE,
                $movement->source, $movement->note, $movement->user_name,
            ];
        }
        if ($truncated) {
            $rows[] = ['Let op: alleen de nieuwste '.self::MAX_ROWS.' mutaties staan in dit bestand. Kies een kortere periode.', null, null, null, null, null, null, null, null, null];
        }

        return new Response($writer->build([['name' => 'Mutaties', 'header' => self::HEADER, 'rows' => $rows]]), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="mutaties-'.now()->timezone('Europe/Amsterdam')->format('Y-m-d').'.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
