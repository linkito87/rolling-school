<?php

namespace App\Http\Middleware;

use Illuminate\Routing\Middleware\ThrottleRequests;

/**
 * Límite de intentos por ruta. El de Laravel cuenta todas las rutas limitadas en un mismo contador
 * (por usuario o por IP), así que pedir el código, escribirlo y la passkey se sumaban entre sí y
 * saltaba «demasiados intentos» sin haberlos hecho. Aquí cada ruta lleva su cuenta.
 */
class Throttle extends ThrottleRequests
{
    protected function resolveRequestSignature($request)
    {
        $who = $request->user()?->getAuthIdentifier() ?? 'ip:'.$request->ip();

        return sha1($request->method().'|'.$request->route()?->uri().'|'.$who);
    }
}
