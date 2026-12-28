<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\ShelfGoods;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Stock\StockText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Books a receipt, correction or count by hand. A count books the difference with the stock at that moment; goods that are
 * off the shelf for a job or an order but not booked off yet count as present (ADR 0180). A receipt
 * with a purchase price puts that price on the FIFO layer and, when it differs, makes it the purchase price of the
 * article (the sale price follows the factor). With a client key the same booking sent again (lost answer) returns the
 * first movement and books nothing.
 */
final class StoreMovementController
{
    public function __invoke(StoreMovementRequest $request, string $article, ArticleDirectory $articles, StockLedger $ledger, AuditLog $audit, ShelfGoods $shelfGoods): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = StockArticle::findOrFail($articles, $article);
        $kind = $request->kind();

        try {
            $movementId = DB::transaction(function () use ($found, $kind, $request, $ledger, $articles, $actor, $shelfGoods): string {
                $ledger->lockedLevel($found['id']);
                $earlier = $ledger->bookedBefore($found['id'], $request->clientId());
                if ($earlier !== null) {
                    return $earlier;
                }
                $delta = $request->quantity();
                $note = $request->note();
                if ($kind === StockMovement::COUNT) {
                    $before = Quantity::parse($ledger->lockedLevel($found['id'])->on_hand);
                    $offShelf = $shelfGoods->counting([$found['id'] => ['counted' => $request->quantity(), 'on_hand' => $before]])[$found['id']] ?? null;
                    $delta = $request->quantity() + ($offShelf['quantity'] ?? 0) - $before;
                    $counted = Quantity::format($request->quantity());
                    $automatic = $offShelf === null ? 'Geteld: '.$counted : StockText::get('off_shelf_note', ['counted' => $counted, 'goods' => $offShelf['text']]);
                    // What the app added is always in the note, next to what the user typed.
                    $note = $note === '' || $offShelf !== null ? implode(' — ', array_filter([$automatic, $note])) : $note;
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
