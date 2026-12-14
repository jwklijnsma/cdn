<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** role:operator lets operators and admins through, role:admin only admins. */
class RequireRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        abort_unless($request->user()?->hasRole($role), 403, 'Your role does not allow this.');

        return $next($request);
    }
}
