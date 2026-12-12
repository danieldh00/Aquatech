<?php

namespace App\Domains\AiConnector;

/**
 * The outcome of the token endpoint: new tokens for a consent, or an OAuth error (RFC 6749, 5.2).
 */
final readonly class IssuedTokens
{
    private function __construct(
        public ?OAuthGrant $grant,
        public string $accessToken = '',
        public string $refreshToken = '',
        public int $expiresIn = 0,
        public string $error = '',
        public string $description = '',
    ) {}

    public static function tokens(OAuthGrant $grant, string $accessToken, string $refreshToken, int $expiresIn): self
    {
        return new self($grant, $accessToken, $refreshToken, $expiresIn);
    }

    public static function error(string $error, string $description): self
    {
        return new self(null, error: $error, description: $description);
    }

    public function failed(): bool
    {
        return $this->error !== '';
    }
}
