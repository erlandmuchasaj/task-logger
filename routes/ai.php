<?php

declare(strict_types=1);

use App\Http\Middleware\ThrottleMcpByIp;
use App\Mcp\Servers\TaskLoggerServer;
use Laravel\Mcp\Facades\Mcp;

// D-93: a bearer access token only (config/sanctum.php has no cookie guard). The per-IP limit runs first, so a flood
// of made-up tokens is counted before it costs a token lookup (D-95); the per-token limit runs once the token is known.
Mcp::web('/mcp', TaskLoggerServer::class)->middleware([ThrottleMcpByIp::class, 'auth:sanctum', 'throttle:mcp']);
