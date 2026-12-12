<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShippingSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/shipping: replaces the shipping settings of the shop (ADR 0123).
 */
final class UpdateShippingController
{
    public function __invoke(UpdateShippingRequest $request, ShippingSettings $shipping, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $saved = $shipping->save($request->config());
        $enabled = array_keys(array_filter($saved['carriers'], static fn (array $carrier): bool => $carrier['enabled']));
        $audit->record('webshop.shipping_updated', $actor->id, ['methods' => implode(',', $enabled), 'pickup' => $saved['pickup']['enabled']]);

        return new JsonResponse(['shipping' => $saved]);
    }
}
