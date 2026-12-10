<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use App\Support\Terms;
use Closure;
use Illuminate\Http\Request;

/** App de familias: hasta aceptar la versión vigente de las condiciones, solo se ve la página para aceptarlas. */
class RequireTerms
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user && ! Impersonation::active() && $user->students()->exists() && Terms::pending($user)) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'Antes tienes que aceptar las condiciones de la escuela.', 'redirect' => '/app/condiciones'], 423);
            }
            if ($request->isMethod('GET')) {
                session(['terms_next' => $request->getRequestUri()]);
            }

            return redirect('/app/condiciones');
        }

        return $next($request);
    }
}
