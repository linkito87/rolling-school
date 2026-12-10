<?php

namespace App\Services;

use App\Mail\Notice;
use App\Mail\OtpMail;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Acceso sin contraseña: códigos por email, inicio de sesión y pasos posteriores. */
class LoginService
{
    private function hash(string $email, string $code): string
    {
        return hash_hmac('sha256', $email.'|'.$code, config('app.key'));
    }

    /** @return array{0: bool, 1: string} [ok, error] */
    public function sendOtp(string $email, ?string $ip): array
    {
        $email = User::normalizeEmail($email);
        $since = now()->subMinutes(15);
        if (OtpCode::where('email', $email)->where('created_at', '>', $since)->count() >= 5
            || OtpCode::where('ip', $ip)->where('created_at', '>', $since)->count() >= 20) {
            return [false, 'Has pedido demasiados códigos. Espera unos minutos e inténtalo de nuevo.'];
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        OtpCode::where('email', $email)->whereNull('used_at')->update(['used_at' => now()]);
        OtpCode::create([
            'email' => $email, 'code_hash' => $this->hash($email, $code),
            'expires_at' => now()->addMinutes(10), 'ip' => $ip,
        ]);
        try {
            Mail::to($email)->send(new OtpMail($code));
        } catch (Throwable $e) {
            Log::error('No se pudo enviar el código a '.$email.': '.$e->getMessage());

            return [false, 'No hemos podido enviar el email. Inténtalo de nuevo en unos minutos.'];
        }

        return [true, ''];
    }

    /** @return array{0: bool, 1: string} */
    public function verifyOtp(string $email, string $code): array
    {
        $email = User::normalizeEmail($email);
        $row = OtpCode::where('email', $email)->whereNull('used_at')->latest('id')->first();
        if (! $row || $row->expires_at->isPast()) {
            return [false, 'El código ha caducado. Pide uno nuevo.'];
        }
        if ($row->attempts >= 5) {
            return [false, 'Demasiados intentos. Pide un código nuevo.'];
        }
        if (! hash_equals($row->code_hash, $this->hash($email, preg_replace('/\D/', '', $code)))) {
            $row->increment('attempts');

            return [false, 'El código no es correcto.'];
        }
        $row->update(['used_at' => now()]);

        return [true, ''];
    }

    /** Enlace de acceso por email: de un solo uso, caduca en 48 horas. Lo envía el equipo desde la ficha. */
    public function sendLink(User $user): void
    {
        $token = bin2hex(random_bytes(24));
        $user->forceFill(['login_link_hash' => hash('sha256', $token), 'login_link_expires_at' => now()->addHours(48)])->save();
        Mail::to($user->email)->send(new Notice('Tu enlace para entrar en Rolling School', [
            'Hola'.($user->name ? ' '.$user->name : '').', con este botón entras directamente en tu app de Rolling School.',
            'El enlace sirve una sola vez y caduca en 48 horas. Después podrás entrar siempre con tu email y el código que te enviamos, o con una passkey.',
        ], url('/entrar/enlace/'.$token), 'Entrar en mi app'));
    }

    public function userForLink(string $token): ?User
    {
        $user = User::where('login_link_hash', hash('sha256', $token))->first();

        return $user && $user->login_link_expires_at?->isFuture() ? $user : null;
    }

    public function consumeLink(User $user): void
    {
        $user->forceFill(['login_link_hash' => null, 'login_link_expires_at' => null])->save();
    }

    public function login(User $user): void
    {
        $user->last_login_at = now();
        if ($user->isSuperAdmin() || in_array($user->email, config('school.admins'), true)) {
            $user->role = 'admin';
        }
        $user->save();

        Auth::login($user, remember: true);
        request()->session()->regenerate();
    }

    /** Tras iniciar sesión: al destino pedido o a la app que corresponde a su rol. */
    public function redirectAfterLogin(): RedirectResponse
    {
        $user = Auth::user();
        $default = $user->isAdmin() ? '/admin' : ($user->role === 'monitor' ? '/monitor' : '/app');

        return redirect(safe_next(session()->pull('next'), $default));
    }
}
