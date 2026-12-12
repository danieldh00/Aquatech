<?php

namespace App\Domains\Mcp;

use App\Domains\AiConnector\ConnectorGrant;
use App\Models\User;

/** One request to the MCP server: the user of the token and the consent (scopes) it was given. */
final readonly class McpCall
{
    public function __construct(public User $user, public ConnectorGrant $grant) {}

    /** Whether the role of the user has this right right now. */
    public function can(string $right): bool
    {
        return $this->user->hasRight($right);
    }
}
