<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Acciones delicadas: exige haber confirmado la identidad (passkey o código) en los últimos 10 minutos. */
class RequireConfirmed
{
    public const MINUTES = 10;

    /** Campos que no se guardan por el camino mientras se confirma. */
    private const SECRET = '/pass|secret|token/i';

    public static function isFresh(): bool
    {
        return (int) session('confirmed_at') > time() - self::MINUTES * 60;
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (self::isFresh()) {
            return $next($request);
        }
        // Después de confirmar se vuelve a donde se estaba, no a «Mi cuenta».
        if ($request->isMethod('GET')) {
            session(['confirm_next' => $request->getRequestUri()]);
        } elseif ($back = self::origin($request)) {
            session(['confirm_next' => $back]);
        }
        if ($request->expectsJson()) {
            return response()->json(['error' => 'Por seguridad, confirma primero que eres tú (te enviaremos un código).', 'confirm' => url('/cuenta/confirmar')], 423);
        }
        $info = 'Por seguridad, confirma que eres tú antes de continuar.';
        if (! $request->isMethod('GET')) {
            // Lo escrito en el formulario se guarda para devolverlo relleno; las contraseñas y claves, no.
            $input = array_filter($request->except(['_token', '_method']), fn ($value) => is_scalar($value) || is_array($value));
            $kept = array_filter($input, fn ($key) => ! preg_match(self::SECRET, (string) $key), ARRAY_FILTER_USE_KEY);
            $dropped = count(array_filter(array_diff_key($input, $kept), fn ($value) => $value !== null && $value !== '')) > 0;
            session(['confirm_input' => $kept, 'confirm_dropped' => $dropped]);
            $info .= ' Después volverás a donde estabas, con lo que habías escrito.';
        } else {
            session()->forget(['confirm_input', 'confirm_dropped']);
        }

        return redirect('/cuenta/confirmar')->with('info', $info);
    }

    /** La página desde la que se envió el formulario, como ruta local («/admin/configuracion?tab=correo»). */
    private static function origin(Request $request): string
    {
        $parts = parse_url((string) url()->previous()) ?: [];
        if (($parts['host'] ?? $request->getHost()) !== $request->getHost()) {
            return '';
        }

        return safe_next(($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : ''), '');
    }
}
