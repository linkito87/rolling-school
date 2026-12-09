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
        $a = config('school.analytics', []);
        $script = $connect = $img = $frame = '';
        if (! empty($a['gtm']) || ! empty($a['ga4'])) {
            $script .= ' https://www.googletagmanager.com';
            $connect .= ' https://www.google-analytics.com https://*.google-analytics.com https://*.analytics.google.com https://www.googletagmanager.com';
            $img .= ' https://www.google-analytics.com https://www.googletagmanager.com https://*.google.com https://*.google.es';
            $frame .= ' https://www.googletagmanager.com';
        }
        if (! empty($a['meta_pixel'])) {
            $script .= ' https://connect.facebook.net';
            $connect .= ' https://www.facebook.com https://connect.facebook.net';
            $img .= ' https://www.facebook.com';
        }
        $response->headers->add([
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), payment=(self "https://js.stripe.com")',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'self'; script-src 'self' https://js.stripe.com{$script}; "
                ."frame-src https://js.stripe.com https://hooks.stripe.com{$frame}; connect-src 'self' https://api.stripe.com{$connect}; worker-src 'self'; manifest-src 'self'; "
                ."img-src 'self' data: https://*.stripe.com{$img}; style-src 'self' 'unsafe-inline'; font-src 'self'; base-uri 'self'; "
                ."form-action 'self'; frame-ancestors 'none'",
        ]);

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
