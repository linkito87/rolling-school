<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use App\Support\Welcome;
use Closure;
use Illuminate\Http\Request;

/**
 * App de familias: la primera vez (o si hay condiciones nuevas que aceptar) solo se ve la bienvenida,
 * que presenta la app, pide aceptar las condiciones y ofrece guardar la tarjeta.
 */
class RequireTerms
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && ! Impersonation::active() && Welcome::pending($user)) {
            // Guardar la tarjeta forma parte de la bienvenida: se deja pasar cuando las condiciones ya están aceptadas.
            if ($request->is('app/api/tarjeta*') && ! Welcome::termsPending($user)) {
                return $next($request);
            }
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Antes tienes que aceptar las condiciones de la escuela.', 'redirect' => '/app/bienvenida'], 423);
            }
            if ($request->isMethod('GET')) {
                session(['terms_next' => $request->getRequestUri()]);
            }

            return redirect('/app/bienvenida');
        }

        return $next($request);
    }
}
