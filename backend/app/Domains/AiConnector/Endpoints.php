<?php

namespace App\Domains\AiConnector;

/**
 * The public addresses of the AI connection. They are the addresses of the old application, so an AI app that was
 * connected before keeps finding the server after the cutover; nginx maps them to the /api routes of Laravel
 * (docs/stand/2026-12-12-ai-koppeling.md). Always built from the configured address of the application (app.url),
 * never from the Host header of the request.
 */
final class Endpoints
{
    /** Path of the MCP server: the "resource" the tokens are for. */
    public const string MCP_PATH = '/app/mcp';

    public const string AUTHORIZE_PATH = '/app/oauth/authorize';

    public const string TOKEN_PATH = '/app/oauth/token';

    public const string REGISTER_PATH = '/app/oauth/register';

    public const string REVOKE_PATH = '/app/oauth/revoke';

    /** The consent screen of the SPA. */
    public const string CONSENT_PATH = '/app/koppelen';

    /** Scheme, host and port of app.url, without a trailing slash: the issuer. */
    public static function origin(): string
    {
        $url = config()->string('app.url');
        $parts = parse_url($url);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return rtrim($url, '/');
        }

        return strtolower($parts['scheme']).'://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    public static function resource(): string
    {
        return self::origin().self::MCP_PATH;
    }

    public static function url(string $path): string
    {
        return self::origin().$path;
    }
}
