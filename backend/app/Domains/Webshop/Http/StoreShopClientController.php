<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\ShopClient;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Makes a new shop client. The token is in this answer only; afterwards only its last four characters are known.
 */
final class StoreShopClientController
{
    public function __invoke(StoreShopClientRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $token = ShopClient::PREFIX.Str::random(48);
        $client = new ShopClient;
        $client->forceFill([
            'name' => $request->name(),
            'token_hash' => ShopClient::hash($token),
            'token_hint' => substr($token, -4),
        ])->save();
        $audit->record('webshop.client_created', $actor->id, ['client' => $client->id, 'name' => $client->name]);

        return new JsonResponse([...ShopClientData::make($client), 'token' => $token], 201, ['Cache-Control' => 'no-store']);
    }
}
