<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShopClient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Revokes a shop client: its token stops working at once. The row stays for the audit trail.
 */
final class RevokeShopClientController
{
    public function __invoke(Request $request, string $client, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = ShopClient::query()->select(ShopClient::COLUMNS)->whereKey($client)->first();
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.client_not_found'), 'code' => 'not_found'], 404);
        }
        if ($found->revoked_at === null) {
            $found->forceFill(['revoked_at' => now()])->save();
            $audit->record('webshop.client_revoked', $actor->id, ['client' => $found->id, 'name' => $found->name]);
        }

        return new JsonResponse(ShopClientData::make($found));
    }
}
