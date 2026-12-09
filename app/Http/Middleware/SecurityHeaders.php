<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), payment=(self "https://js.stripe.com")',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' https://js.stripe.com; "
                ."frame-src https://js.stripe.com https://hooks.stripe.com; connect-src 'self' https://api.stripe.com; worker-src 'self'; manifest-src 'self'; "
                ."img-src 'self' data: https://*.stripe.com; style-src 'self' 'unsafe-inline'; font-src 'self'; base-uri 'self'; "
                ."form-action 'self'; frame-ancestors 'none'",
        ]);

        return $response;
    }
}
