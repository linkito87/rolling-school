<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LoginService;
use App\Support\Audit;
use App\Support\Impersonation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(private LoginService $login) {}

    /* ---------- Email + código de un solo uso ---------- */

    public function loginForm(Request $request)
    {
        $next = safe_next($request->query('next'), '');
        if (Auth::check()) {
            return $this->login->redirectAfterLogin();
        }
        session(['next' => $next ?: null]);

        return view('auth.login', ['title' => 'Entrar', 'email' => (string) $request->query('email'), 'next' => $next]);
    }

    public function sendCode(Request $request)
    {
        $email = User::normalizeEmail((string) $request->input('email'));
        if (strlen($email) > 190 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return redirect('/entrar')->with('error', 'Escribe un email válido.');
        }
        [$ok, $error] = $this->login->sendOtp($email, $request->ip());
        if (! $ok) {
            return redirect('/entrar?email='.rawurlencode($email))->with('error', $error);
        }
        session(['otp_email' => $email]);

        return redirect('/entrar/codigo');
    }

    public function codeForm()
    {
        if (! session('otp_email')) {
            return redirect('/entrar');
        }

        return view('auth.code', ['title' => 'Introduce tu código', 'email' => session('otp_email')]);
    }

    public function verifyCode(Request $request)
    {
        $email = session('otp_email');
        if (! $email) {
            // Un segundo envío del mismo código (doble toque): si ya está dentro, a su app.
            return Auth::check() ? $this->login->enter() : redirect('/entrar');
        }
        [$ok, $error] = $this->login->verifyOtp($email, (string) $request->input('code'));
        if (! $ok) {
            Audit::log('login.failed', $email);

            return redirect('/entrar/codigo')->with('error', $error);
        }
        session()->forget('otp_email');
        $user = User::forVerifiedEmail($email);
        $this->login->login($user);
        session(['confirmed_at' => time()]);
        Audit::log('login.otp', $email, null, $user->id);

        return $this->login->enter();
    }

    public function resendCode(Request $request)
    {
        $email = session('otp_email');
        if (! $email) {
            return redirect('/entrar');
        }
        [$ok, $error] = $this->login->sendOtp($email, $request->ip());

        return redirect('/entrar/codigo')->with($ok ? 'ok' : 'error', $ok ? 'Te hemos enviado un código nuevo.' : $error);
    }

    public function linkForm(Request $request, string $token)
    {
        $user = $this->login->userForLink($token);

        return view('auth.link', ['title' => 'Entrar', 'token' => $token, 'user' => $user, 'next' => safe_next($request->query('next'), '')]);
    }

    public function linkLogin(Request $request, string $token)
    {
        $user = $this->login->userForLink($token);
        if (! $user) {
            return redirect('/entrar')->with('error', 'El enlace ha caducado o ya se ha usado. Entra con tu email y te enviamos un código.');
        }
        $this->login->consumeLink($user);
        $this->login->login($user);
        Audit::log('login.link', $user->email, null, $user->id);
        if ($next = safe_next($request->input('next'), '')) {
            session()->put('next', $next);
        }

        return $this->login->enter();
    }

    public function stopImpersonating()
    {
        return redirect(Impersonation::stop())->with('ok', 'Has vuelto al administrador.');
    }

    public function logout(Request $request)
    {
        if (Impersonation::active()) {
            return $this->stopImpersonating();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
