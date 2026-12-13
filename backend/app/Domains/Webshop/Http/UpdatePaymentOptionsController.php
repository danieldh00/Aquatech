<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\PaymentOptions;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/payment: saves how customers may pay in the shop.
 */
final class UpdatePaymentOptionsController
{
    public function __invoke(UpdatePaymentOptionsRequest $request, PaymentOptions $options, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $options->save([
            'online' => $request->boolean('online'),
            'on_account' => $request->string('on_account')->toString(),
            'hold_hours' => $request->integer('hold_hours'),
            'payment_reminder' => $request->boolean('payment_reminder'),
            'account_hold_days' => $request->integer('account_hold_days'),
        ]);
        $audit->record('webshop.payment_options_updated', $actor->id, $options->all());

        return new JsonResponse(['payment' => $options->all()]);
    }
}
