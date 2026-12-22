<?php

use App\Domains\AiConnector\Http\AuthenticateConnectorToken;
use App\Domains\Mcp\Http\DownloadReportController;
use App\Domains\Mcp\Http\McpController;
use App\Domains\Mcp\Http\McpGuard;
use App\Domains\Mcp\Http\McpMethodNotAllowedController;
use App\Domains\Mcp\Http\ToolCatalogueController;
use Illuminate\Support\Facades\Route;

/*
 * The MCP server of the AI connection (ADR 0065). AI apps know it as /app/mcp (the "resource" of the tokens, ADR 0025);
 * nginx maps that path here at the switch-over. Per visitor a wide limit before the token check (an invalid token
 * would otherwise cost a query without bound), per connection a limit per message in the controller.
 */
Route::post('/mcp', McpController::class)
    ->middleware(['throttle:1200,1,mcp-visitor', McpGuard::class, AuthenticateConnectorToken::class])
    ->name('mcp');
// No own stream (Server-Sent Events) and no sessions: only POST exists.
Route::match(['get', 'put', 'patch', 'delete'], '/mcp', McpMethodNotAllowedController::class);

// An Excel report the AI app made: only for the same user, signed in, for 15 minutes.
Route::get('/mcp-download/{token}', DownloadReportController::class)
    ->middleware(['auth:sanctum', 'throttle:60,1,mcp-download'])
    ->where('token', '[A-Za-z0-9_-]{43}')
    ->name('mcp.download');

// Overview for Beheer: which tools exist, what they need and which ones follow later.
Route::get('/admin/ai-connector/tools', ToolCatalogueController::class)
    ->middleware(['auth:sanctum', 'right:instellingen', 'throttle:60,1,mcp-catalogue'])
    ->name('mcp.catalogue');
