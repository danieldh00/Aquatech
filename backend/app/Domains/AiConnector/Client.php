<?php

namespace App\Domains\AiConnector;

/**
 * A registered AI app, read from its signed client_id.
 */
final readonly class Client
{
    /**
     * @param  list<string>  $redirectUris
     */
    public function __construct(
        public string $hash,
        public string $name,
        public array $redirectUris,
    ) {}

    /**
     * The return address of an authorization request: the given one when it was registered (and still allowed),
     * or the only registered one when none is given. Null when it does not match.
     */
    public function redirectUri(string $given): ?string
    {
        $uri = $given !== '' ? $given : (count($this->redirectUris) === 1 ? $this->redirectUris[0] : '');

        return in_array($uri, $this->redirectUris, true) && RedirectUris::allowed($uri) ? $uri : null;
    }
}
