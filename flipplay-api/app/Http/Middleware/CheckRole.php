<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Memastikan user yang sedang login memiliki salah satu role yang diizinkan.
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = auth('api')->user();

        if (!$user) {
            return response()->json([
                'message' => 'Unauthenticated',
            ], 401);
        }

        if (!in_array($user->role, $roles, true)) {
            $allowedRoles = implode(', ', $roles);

            return response()->json([
                'message' => "Forbidden: Access restricted to {$allowedRoles} role",
            ], 403);
        }

        return $next($request);
    }
}
