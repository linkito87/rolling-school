<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Candado temporal: mientras SITE_LOCK esté activo, nadie ve la web sin la contraseña de acceso.
 * No afecta al webhook de Stripe ni al retorno de Apple (routes/external.php), que no pasan por aquí.
 */
class SiteLock
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('school.site_lock') || $request->session()->get('site_unlocked') === true || $request->is('acceso')) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['error' => 'Web en preparación.'], 401);
        }

        return response()->view('lock', [], 401)->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
