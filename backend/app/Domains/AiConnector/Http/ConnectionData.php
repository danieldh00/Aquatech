<?php

namespace App\Domains\AiConnector\Http;

use App\Domains\AiConnector\OAuthGrant;
use App\Domains\AiConnector\RedirectUris;
use App\Domains\AiConnector\Scopes;

/**
 * The fields of a connection the API shows: never a hash, fingerprint or token.
 */
final class ConnectionData
{
    /**
     * @return array<string, mixed>
     */
    public static function from(OAuthGrant $grant, bool $withUser): array
    {
        $data = [
            'id' => $grant->id,
            'app' => $grant->client_name,
            'host' => RedirectUris::host($grant->redirect_uri),
            'scopes' => self::scopes($grant->scopes),
            'created_at' => $grant->created_at?->toIso8601ZuluString(),
            'last_used_at' => $grant->last_used_at?->toIso8601ZuluString(),
            'valid_until' => $grant->validUntil()->toIso8601ZuluString(),
        ];
        if ($withUser) {
            $data['user'] = ['id' => $grant->user_id, 'name' => $grant->user->name ?? ''];
        }

        return $data;
    }

    /**
     * @param  list<string>  $scopes
     * @return list<array{key: string, label: string}>
     */
    public static function scopes(array $scopes): array
    {
        return array_map(static fn (string $scope): array => ['key' => $scope, 'label' => Scopes::label($scope)], $scopes);
    }
}
