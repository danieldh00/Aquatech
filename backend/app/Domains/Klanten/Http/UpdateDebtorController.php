<?php

namespace App\Domains\Klanten\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\Debtor;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes the data of a debtor; the match key follows the new e-mail address or name.
 */
final class UpdateDebtorController
{
    public function __invoke(UpdateDebtorRequest $request, Debtor $debtor, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $fields = $request->debtorFields();

        $debtor->forceFill([...$fields, 'match_key' => Debtor::matchKey($fields['email'], $fields['name'])])->save();
        $audit->record('klanten.debtor_updated', $actor->id, ['target' => $debtor->id]);

        return new JsonResponse(DebtorData::from($debtor));
    }
}
