<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Returns\ReturnOptions;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/return-settings: saves the cooling-off period of private customers.
 */
final class UpdateReturnOptionsController
{
    public function __invoke(UpdateReturnOptionsRequest $request, ReturnOptions $options, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $options->save(['cooling_off_days' => $request->integer('cooling_off_days'), 'receipt_days' => $request->integer('receipt_days')]);
        $audit->record('webshop.return_options_updated', $actor->id, $options->all());

        return new JsonResponse(['returns' => $options->all()]);
    }
}
