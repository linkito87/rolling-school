<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** role:monitor permite monitores y administradores; role:admin, solo administradores. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        abort_unless($user && ($role === 'admin' ? $user->isAdmin() : $user->isMonitor()), 403);

        return $next($request);
    }
}
