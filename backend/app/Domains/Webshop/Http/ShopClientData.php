<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShopClient;

/**
 * A shop client as the screen sees it: never the token or its hash, only the last four characters.
 */
final class ShopClientData
{
    /**
     * @return array{id: string, name: string, token_hint: string, last_used_at: string|null, revoked_at: string|null, created_at: string|null}
     */
    public static function make(ShopClient $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'token_hint' => $client->token_hint,
            'last_used_at' => $client->last_used_at?->toIso8601ZuluString(),
            'revoked_at' => $client->revoked_at?->toIso8601ZuluString(),
            'created_at' => $client->created_at?->toIso8601ZuluString(),
        ];
    }
}
