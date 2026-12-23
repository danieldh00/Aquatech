<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Quotes\DocumentChain;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /api/document-chain?kind=quote|order|work_order|invoice|shipment&id=…: the quote, orders, work orders, invoices and
 * shipments that belong together (TAK-0144), for the chain of links on each of those screens. Asking needs the right of
 * the screen the document is on (403); a document of another organization, or a quote of someone else, is 404.
 */
final class DocumentChainController
{
    public function __invoke(DocumentChainRequest $request, DocumentChain $chain): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            throw new AccessDeniedHttpException;
        }
        $kind = $request->string('kind')->toString();
        if (! DocumentChain::mayOpen($user, $kind)) {
            throw new AccessDeniedHttpException;
        }
        $id = $request->string('id')->toString();
        $items = $chain->of($kind, $id, $user);
        if ($items === null) {
            throw new NotFoundHttpException;
        }

        return new JsonResponse(['items' => $items, 'terms' => $chain->acceptedTerms($kind, $id, $user)]);
    }
}
