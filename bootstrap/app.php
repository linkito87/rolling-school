<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\ReadOnlyWhileImpersonating;
use App\Http\Middleware\RequireConfirmed;
use App\Http\Middleware\RequireTerms;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SiteLock;
use App\Http\Middleware\Throttle;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], base_path('routes/external.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['role' => EnsureRole::class, 'confirmed' => RequireConfirmed::class, 'terms' => RequireTerms::class, 'throttle' => Throttle::class]);
        $middleware->web(append: [SecurityHeaders::class, SiteLock::class, ReadOnlyWhileImpersonating::class]);
        // Preferencias de la barra de instalación: las escribe el navegador (JS), no van cifradas.
        $middleware->encryptCookies(except: ['rs_install_app', 'rs_install_monitor']);
        $middleware->redirectGuestsTo(fn (Request $request) => '/entrar?next='.rawurlencode($request->getRequestUri()));
        $middleware->trustProxies(at: explode(',', env('TRUSTED_PROXIES', '127.0.0.1'))); // Plesk: nginx delante de Apache
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Demasiados intentos: se dice en el propio formulario cuánto hay que esperar, no en una página de error.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            $secs = max(1, (int) ($e->getHeaders()['Retry-After'] ?? 60));
            $wait = $secs > 90 ? ceil($secs / 60).' minutos' : ($secs === 1 ? '1 segundo' : $secs.' segundos');
            $text = 'Demasiados intentos seguidos. Espera '.$wait.' y vuelve a probar.';
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['error' => $text], 429, $e->getHeaders());
            }
            if ($request->isMethod('GET')) {
                return null;
            }

            return back()->withInput($request->except(['_token', 'password', 'code']))->with('error', $text);
        });
    })->create();
