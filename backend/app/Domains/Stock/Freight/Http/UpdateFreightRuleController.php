<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Freight\FreightRules;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Saves the freight rule of an article or category; "volgens categorie" (mode empty) removes it.
 */
final class UpdateFreightRuleController
{
    public function __invoke(FreightRuleRequest $request, string $subject, FreightRules $rules, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $kind = FreightRuleRequest::kindOf($request);
        if ($rules->view($kind, $subject) === null) {
            throw new NotFoundHttpException($kind === FreightRules::ARTICLE ? 'Artikel niet gevonden.' : 'Categorie niet gevonden.');
        }
        $rules->set($kind, $subject, $request->mode(), $request->pct(), $request->perQuantity(), $request->unit());
        $audit->record('freight.rule_updated', $actor->id, ['kind' => $kind, 'id' => $subject, 'mode' => $request->mode() === '' ? 'volgens categorie' : $request->mode()]);

        return new JsonResponse($rules->view($kind, $subject));
    }
}
