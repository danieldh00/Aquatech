<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\CostLayers;
use App\Domains\Stock\LayerPriceFixed;
use App\Domains\Stock\StockText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * PUT /api/stock/articles/{article}/layers/{layer} (Melding: TAK-0058): fills in the purchase price of a FIFO layer
 * with an unknown price (or of the opening stock). Everything that was already taken from the layer gets the same
 * price, so margin and stock value are right again. A price that came with a receipt is refused (409).
 */
final class UpdateLayerCostController
{
    public function __invoke(UpdateLayerCostRequest $request, string $article, string $layer, ArticleDirectory $articles, CostLayers $layers, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = StockArticle::findOrFail($articles, $article);
        try {
            $done = DB::transaction(fn (): ?string => $layers->setUnknownCost($found['id'], $layer, $request->unitCostCents()));
        } catch (LayerPriceFixed) {
            return new JsonResponse(['message' => StockText::get('layer_price_fixed'), 'code' => 'layer_price_fixed'], 409);
        }
        if ($done === null) {
            throw new NotFoundHttpException('Laag niet gevonden.');
        }
        $audit->record('stock.layer_cost_set', $actor->id, ['article' => $found['code'], 'layer' => $layer, 'unit_cost_cents' => $request->unitCostCents()]);

        return new JsonResponse(['layer_id' => $layer, 'unit_cost_cents' => $request->unitCostCents()]);
    }
}
