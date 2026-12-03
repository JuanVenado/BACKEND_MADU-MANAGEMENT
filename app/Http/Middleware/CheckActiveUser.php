<?php

namespace App\Http\Middleware;

use App\Models\Usuario;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckActiveUser
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof Usuario) {
            return response()->json([
                'message' => 'No autenticado.',
                'error' => 'unauthenticated',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($user->activo === false) {
            return response()->json([
                'message' => 'La cuenta está desactivada.',
                'error' => 'inactive_account',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
