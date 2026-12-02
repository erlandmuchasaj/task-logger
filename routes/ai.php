<?php

declare(strict_types=1);

use App\Mcp\Servers\TaskLoggerServer;
use Laravel\Mcp\Facades\Mcp;

// D-93: a bearer access token only (config/sanctum.php has no cookie guard), and a per-token rate limit.
Mcp::web('/mcp', TaskLoggerServer::class)->middleware(['auth:sanctum', 'throttle:mcp']);
