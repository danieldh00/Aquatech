<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Cancels a price that waits for its effective date (ADR 0127); the current price stays.
 */
final class DeletePriceChangeController
{
    public function __invoke(Request $request, string $change, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = SupplierPriceChange::query()->select(['id', 'article_id', 'effective_on'])->find($change);
        abort_if($found === null, 404);
        $found->delete();
        $audit->record('purchasing.price_change_cancelled', $actor->id, ['article' => $found->article_id, 'effective_on' => $found->effective_on->toDateString()]);

        return response()->noContent();
    }
}
