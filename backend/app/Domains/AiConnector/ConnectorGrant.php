<?php

namespace App\Domains\AiConnector;

/**
 * The consent behind an MCP request, as AuthenticateConnectorToken leaves it on the request for the tools.
 */
final readonly class ConnectorGrant
{
    public const string ATTRIBUTE = 'ai_connector_grant';

    /**
     * @param  list<string>  $scopes
     */
    public function __construct(public string $id, public array $scopes) {}

    public function has(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
