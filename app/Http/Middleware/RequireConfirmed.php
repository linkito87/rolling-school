<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Acciones delicadas: exige haber confirmado la identidad (passkey o código) en los últimos 10 minutos. */
class RequireConfirmed
{
    public const MINUTES = 10;

    public static function isFresh(): bool
    {
        return (int) session('confirmed_at') > time() - self::MINUTES * 60;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::isFresh()) {
            return $next($request);
        }
        $back = $request->isMethod('GET') ? $request->getRequestUri() : (url()->previous() ?: '/');
        session(['confirm_next' => $back]);

        return redirect('/cuenta/confirmar')->with('info', 'Por seguridad, confirma que eres tú antes de continuar.');
    }
}
