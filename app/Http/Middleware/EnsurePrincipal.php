<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsurePrincipal
{
    /**
     * Only the Principal (the admin) may pass. Use after auth:sanctum.
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user || !$user->isPrincipal()) {
            return response()->json([
                'isSuccess' => false,
                'message' => 'Only the Principal can do this.',
            ], 403);
        }

        return $next($request);
    }
}
