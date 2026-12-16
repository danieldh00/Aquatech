<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\DocumentChain;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /api/document-chain?kind=quote|order|work_order|invoice|shipment&id=…: the quote, orders, work orders, invoices and
 * shipments that belong together (TAK-0144), for the chain of links on each of those screens. Asking needs the right of
 * the screen the document is on (403); a document of another organization, or a quote of someone else, is 404.
 */
final class DocumentChainController
{
    public function __invoke(Request $request, DocumentChain $chain): JsonResponse
    {
        $request->validate([
            'kind' => ['required', 'string', Rule::in(DocumentChain::KINDS)],
            'id' => ['required', 'uuid'],
        ]);
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AccessDeniedHttpException;
        }
        $kind = $request->string('kind')->toString();
        if (! $user->hasRight(DocumentChain::RIGHTS[$kind])) {
            throw new AccessDeniedHttpException;
        }
        $items = $chain->of($kind, $request->string('id')->toString(), $user);
        if ($items === null) {
            throw new NotFoundHttpException;
        }

        return new JsonResponse(['items' => $items]);
    }
}
