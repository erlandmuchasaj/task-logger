<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * D-95: counts every /mcp request per IP before authentication. It is its own class because Laravel sorts the
 * `throttle` middleware after `auth` (the middleware priority list), so `throttle:...` listed first would still run last.
 */
final class ThrottleMcpByIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = 'mcp-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, (int) config('task-logger.mcp.requests_per_minute_per_ip'))) {
            throw new ThrottleRequestsException(headers: ['Retry-After' => RateLimiter::availableIn($key)]);
        }

        RateLimiter::hit($key);

        return $next($request);
    }
}
