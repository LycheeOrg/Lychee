<?php

/**
 * SPDX-License-Identifier: MIT
 * Copyright (c) 2017-2018 Tobias Reich
 * Copyright (c) 2018-2026 LycheeOrg.
 */

namespace App\Http\Controllers;

use App\Mcp\Servers\LycheeServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;

/*
|--------------------------------------------------------------------------
| MCP server (Feature 125, ADR-125-01)
|--------------------------------------------------------------------------
|
| Registered with the `mcp` middleware group (features.mcp, no session).
| `mcp_access` is added after laravel/mcp's own middleware so that its 401
| goes through `AddWwwAuthenticateHeader`.
*/
Mcp::web('/mcp', LycheeServer::class)->middleware('mcp_access');

// laravel/mcp answers GET and DELETE with an empty 405, which the global
// `FixStatusCode` middleware turns into 204. These routes replace them
// (same method and URI) with a 405 that has a body. The server is stateless:
// there is no event stream to open and no session to delete.
$method_not_allowed = fn (): JsonResponse => response()->json([
	'jsonrpc' => '2.0',
	'error' => ['code' => -32000, 'message' => 'Method not allowed: use POST.'],
], 405)->header('Allow', 'POST');
Route::get('/mcp', $method_not_allowed);
Route::delete('/mcp', $method_not_allowed);
