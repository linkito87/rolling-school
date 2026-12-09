<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** role:monitor permite monitores y administradores; role:admin, solo administradores; role:superadmin, solo el superadmin. */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $role): Response
    {
        $user = $request->user();
        abort_unless($user && match ($role) {
            'superadmin' => $user->isSuperAdmin(),
            'admin' => $user->isAdmin(),
            default => $user->isMonitor(),
        }, 403);

        return $next($request);
    }
}
