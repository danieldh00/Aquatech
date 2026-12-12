<?php

namespace App\Domains\AiConnector;

/**
 * A checked authorization request that waits for the user's decision on the consent screen. Bound to the first
 * signed-in user who opens it.
 */
final readonly class PendingRequest
{
    /**
     * @param  list<string>  $scopes  the requested scopes (the consent filters them on the user's rights)
     */
    public function __construct(
        public string $clientHash,
        public string $clientName,
        public string $redirectUri,
        public string $state,
        public string $codeChallenge,
        public array $scopes,
        public string $resource,
        public ?string $userId = null,
    ) {}

    public function appLabel(): string
    {
        return RedirectUris::appLabel($this->redirectUri, $this->clientName);
    }

    public function forUser(string $userId): self
    {
        return new self($this->clientHash, $this->clientName, $this->redirectUri, $this->state, $this->codeChallenge, $this->scopes, $this->resource, $userId);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'clientHash' => $this->clientHash,
            'clientName' => $this->clientName,
            'redirectUri' => $this->redirectUri,
            'state' => $this->state,
            'codeChallenge' => $this->codeChallenge,
            'scopes' => $this->scopes,
            'resource' => $this->resource,
            'userId' => $this->userId,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): ?self
    {
        $text = [];
        foreach (['clientHash', 'clientName', 'redirectUri', 'state', 'codeChallenge', 'resource'] as $key) {
            if (! is_string($data[$key] ?? null)) {
                return null;
            }
            $text[$key] = $data[$key];
        }
        $scopes = $data['scopes'] ?? null;
        if (! is_array($scopes)) {
            return null;
        }
        $userId = $data['userId'] ?? null;

        return new self(
            $text['clientHash'], $text['clientName'], $text['redirectUri'], $text['state'], $text['codeChallenge'],
            array_values(array_filter($scopes, is_string(...))), $text['resource'], is_string($userId) ? $userId : null,
        );
    }
}
