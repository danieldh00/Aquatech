<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Books a receipt, correction or count by hand. A count books the difference with the stock at that moment. A receipt
 * with a purchase price puts that price on the FIFO layer and, when it differs, makes it the purchase price of the
 * article (the sale price follows the factor). With a client key the same booking sent again (lost answer) returns the
 * first movement and books nothing.
 */
final class StoreMovementController
{
    public function __invoke(StoreMovementRequest $request, string $article, ArticleDirectory $articles, StockLedger $ledger, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = StockArticle::findOrFail($articles, $article);
        $kind = $request->kind();

        try {
            $movementId = DB::transaction(function () use ($found, $kind, $request, $ledger, $articles, $actor): string {
                $ledger->lockedLevel($found['id']);
                $earlier = $ledger->bookedBefore($found['id'], $request->clientId());
                if ($earlier !== null) {
                    return $earlier;
                }
                $delta = $request->quantity();
                $note = $request->note();
                if ($kind === StockMovement::COUNT) {
                    $before = Quantity::parse($ledger->lockedLevel($found['id'])->on_hand);
                    $delta = $request->quantity() - $before;
                    $note = $note !== '' ? $note : 'Geteld: '.Quantity::format($request->quantity());
                }
                $unitCost = $request->unitCost();
                $id = $ledger->bookFor($found, $delta, $kind, StockLedger::manualSource($request->clientId()), $note, $actor, $unitCost ?? false);
                if ($unitCost !== null) {
                    $articles->setCostPrice($found['id'], $unitCost, $actor->id, 'ontvangst');
                }

                return $id;
            });
        } catch (StockException $error) {
            throw ValidationException::withMessages(['quantity' => [$error->getMessage()]]);
        }
        $audit->record('stock.booked', $actor->id, ['article' => $found['code'], 'kind' => $kind]);

        $movement = StockMovement::query()->select(['id', 'article_id', 'kind', 'quantity', 'balance', 'source', 'note', 'user_name', 'created_at'])->findOrFail($movementId);

        return new JsonResponse(StockData::movement($movement, $found), 201);
    }
}
