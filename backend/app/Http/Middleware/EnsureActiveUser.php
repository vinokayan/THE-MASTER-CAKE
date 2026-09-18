<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $user->is_active) {
            return response()->json([
                'message' => 'Your account is inactive.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
