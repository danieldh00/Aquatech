<?php

namespace App\Domains\Stock\Http;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockException;
use App\Domains\Stock\StockLedger;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Makes pieces of a composed product from its parts, or takes them apart again (Melding: TAK-0373).
 */
final class StoreAssemblyController
{
    public function __invoke(StoreAssemblyRequest $request, string $article, ArticleDirectory $articles, StockLedger $ledger, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = StockArticle::findOrFail($articles, $article);
        try {
            $made = $ledger->assemble($found, $request->quantity(), $request->note(), $actor, $request->clientId());
        } catch (StockException $error) {
            throw ValidationException::withMessages(['quantity' => [$error->getMessage()]]);
        }
        if ($made) {
            $audit->record('stock.assembled', $actor->id, ['article' => $found['code'], 'quantity' => Quantity::format($request->quantity())]);
        }

        return new Response(status: 204);
    }
}
