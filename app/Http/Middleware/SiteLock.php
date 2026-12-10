<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Candado temporal: mientras SITE_LOCK esté activo, nadie ve la web sin la contraseña de acceso.
 * No afecta al webhook de Stripe ni al retorno de Apple (routes/external.php), que no pasan por aquí.
 *
 * La contraseña se pide una vez por navegador: queda en una cookie propia (`rs_gate`) que dura hasta
 * que se cierra. No depende de la sesión, así que entrar, salir o que la sesión caduque no la vuelve a pedir.
 */
class SiteLock
{
    public const COOKIE = 'rs_gate';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('school.site_lock') || $request->is('acceso')) {
            return $next($request);
        }
        if (self::opened($request)) {
            return $next($request);
        }
        if ($request->hasSession() && $request->session()->get('site_unlocked') === true) {
            // Lo abrió en esta sesión y el navegador aún no tiene la cookie: se le pone.
            $response = $next($request);
            $response->headers->setCookie(self::cookie());

            return $response;
        }
        if ($request->expectsJson()) {
            return response()->json(['error' => 'Web en preparación.'], 401);
        }

        return response()->view('lock', ['next' => $request->isMethod('GET') ? $request->getRequestUri() : '/'], 401)
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Cache-Control', 'no-store');
    }

    /** ¿Este navegador ya ha escrito la contraseña (la de ahora)? */
    public static function opened(Request $request): bool
    {
        $value = $request->cookie(self::COOKIE);

        return is_string($value) && hash_equals(self::token(), $value);
    }

    /** Cookie de navegador (sin fecha: dura hasta que se cierra). Va cifrada, como el resto. */
    public static function cookie(): Cookie
    {
        return cookie(self::COOKIE, self::token(), 0, null, null, null, true, false, 'lax');
    }

    /** Depende de la contraseña: si se cambia, las cookies anteriores dejan de valer. */
    private static function token(): string
    {
        return hash_hmac('sha256', (string) config('school.site_lock_hash'), (string) config('app.key'));
    }
}
