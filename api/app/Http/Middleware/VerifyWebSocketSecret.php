<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware to verify WebSocket server secret for server-to-server communication.
 * This protects internal endpoints from unauthorized access.
 */
class VerifyWebSocketSecret
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedSecret = config('services.websocket.secret');
        $providedSecret = $request->header('X-WebSocket-Secret');

        if (!$expectedSecret || !$providedSecret || !hash_equals($expectedSecret, $providedSecret)) {
            return response()->json([
                'error' => 'Unauthorized. Invalid or missing WebSocket secret.',
            ], 403);
        }

        return $next($request);
    }
}
