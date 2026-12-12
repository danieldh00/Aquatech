<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShopClient;
use Illuminate\Http\JsonResponse;

/**
 * The clients of the webshop API, newest first.
 */
final class ListShopClientsController
{
    public function __invoke(): JsonResponse
    {
        $clients = ShopClient::query()->select(ShopClient::COLUMNS)->orderByDesc('created_at')->limit(100)->get();

        return new JsonResponse(['clients' => $clients->map(fn (ShopClient $client): array => ShopClientData::make($client))->values()]);
    }
}
