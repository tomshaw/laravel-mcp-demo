<?php

use App\Mcp\Servers\AssistantServer;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| Assistant MCP Server
|--------------------------------------------------------------------------
|
| Answers questions over the read-only sales dataset. Protected by
| the web auth guard (Fortify session) so $request->user() is available for
| authorization, and throttled via the "mcp" rate limiter defined in
| AppServiceProvider.
|
*/

Mcp::web('/mcp/assistant', AssistantServer::class)
    ->middleware(['auth', 'throttle:mcp']);

/*
|--------------------------------------------------------------------------
| Local (stdio) registration
|--------------------------------------------------------------------------
|
| The same server over stdio, for local development. Claude Desktop launches
| it directly via "php artisan mcp:start assistant" — no running web server
| and no mcp-remote bridge required. See Tutorial.md, Part 4.
|
*/

Mcp::local('assistant', AssistantServer::class);
