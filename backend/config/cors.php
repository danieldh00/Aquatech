<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (Melding: TAK-0189)
|--------------------------------------------------------------------------
|
| The SPA, the shop and the PWA call the API from their own origin and need no CORS. Only the AI connection (MCP and
| its OAuth endpoints, ADR 0025) may be called from another origin: it works with bearer tokens, never with the
| session cookie, so credentials stay off. Every other /api address answers without CORS headers, so a browser on
| another site cannot read it.
|
*/

return [

    'paths' => ['api/mcp', 'api/oauth/*'],

    'allowed_methods' => ['GET', 'POST', 'OPTIONS'],

    'allowed_origins' => ['*'],

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Authorization', 'Content-Type', 'Accept', 'Mcp-Session-Id', 'Mcp-Protocol-Version', 'Last-Event-ID'],

    'exposed_headers' => ['Mcp-Session-Id', 'WWW-Authenticate'],

    'max_age' => 600,

    'supports_credentials' => false,

];
