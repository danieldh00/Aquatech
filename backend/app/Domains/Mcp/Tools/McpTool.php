<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\McpCall;

/**
 * One tool of the MCP server. A tool works only with every scope it names in the consent and one of its rights in the
 * role of the user right now. The name and the definition (input schema) are the contract with the AI apps: the same
 * as in the old application, so a connected app keeps working.
 */
interface McpTool
{
    public function name(): string;

    /**
     * Scopes of the consent this tool needs (all of them).
     *
     * @return list<string>
     */
    public function scopes(): array;

    /**
     * Rights of the role, any one of them.
     *
     * @return list<string>
     */
    public function rights(): array;

    /** lezen, concept or schrijft (overview in Beheer). */
    public function kind(): string;

    /**
     * Title, description, inputSchema and annotations, as MCP lists them.
     *
     * @return array<string, mixed>
     */
    public function definition(): array;

    /**
     * Runs the tool. The answer is a ToolResult array (content, structuredContent, isError).
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    public function run(array $arguments, McpCall $call): array;
}
