<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves minimum, "order up to" and location of an article. An article group has no stock of its own.
 */
final class UpdateStockSettingsController
{
    public function __invoke(UpdateStockSettingsRequest $request, string $article, ArticleDirectory $articles, StockLedger $ledger, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = StockArticle::findOrFail($articles, $article);
        if ($found['is_group']) {
            throw ValidationException::withMessages(['min_qty' => [StockText::get('group')]]);
        }

        DB::transaction(function () use ($found, $request, $ledger): void {
            $level = $ledger->lockedLevel($found['id']);
            StockLevel::query()->whereKey($level->id)->update([
                'min_qty' => Quantity::forDatabase($request->minimum()),
                'reorder_qty' => $request->reorder() === null ? null : Quantity::forDatabase($request->reorder()),
                'location' => $request->location(),
                'updated_at' => now(),
            ]);
        });
        $audit->record('stock.settings_updated', $actor->id, ['article' => $found['code']]);

        return new JsonResponse(['article_id' => $found['id'], 'min_qty' => Quantity::format($request->minimum()), 'reorder_qty' => $request->reorder() === null ? null : Quantity::format($request->reorder()), 'location' => $request->location()]);
    }
}
