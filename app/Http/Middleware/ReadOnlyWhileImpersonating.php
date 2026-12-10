<?php

namespace App\Http\Middleware;

use App\Support\Impersonation;
use Closure;
use Illuminate\Http\Request;

/** Mientras un administrador ve la app como una familia, no se puede cambiar nada. */
class ReadOnlyWhileImpersonating
{
    private const ALLOWED = ['volver-admin', 'salir'];

    public function handle(Request $request, Closure $next)
    {
        if (Impersonation::active() && ! $request->isMethod('GET') && ! $request->isMethod('HEAD') && ! in_array($request->path(), self::ALLOWED, true)) {
            $msg = 'Estás viendo la app como esta familia: es solo para mirar, no se puede cambiar nada.';
            if ($request->expectsJson()) {
                return response()->json(['error' => $msg], 423);
            }

            return back()->with('error', $msg);
        }

        return $next($request);
    }
}
