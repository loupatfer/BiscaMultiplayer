<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckBlockedStatus
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && $request->user()->blocked) {

            $request->user()->currentAccessToken()->delete();

            return response()->json([
                'message' => 'Your account has been blocked by an administrator.'
            ], 403);
        }

        return $next($request);
    }
}
