<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * «Ver como el alumno»: un administrador entra en la app con la cuenta de una familia para ver lo mismo que ve ella.
 * Es solo para mirar: mientras dura no se puede guardar nada (ReadOnlyWhileImpersonating) y no se envía ningún código.
 */
class Impersonation
{
    public static function active(): bool
    {
        return (bool) session('impersonator_id');
    }

    public static function impersonator(): ?User
    {
        return self::active() ? User::find(session('impersonator_id')) : null;
    }

    public static function start(User $admin, User $account, string $back): void
    {
        Audit::log('impersonate', $account->email);
        Auth::login($account);
        session()->regenerate();
        session()->forget(['confirmed_at', 'terms_opened']);
        // Solo la ruta (url()->previous() viene con dominio y safe_next solo acepta rutas propias).
        $path = (string) parse_url($back, PHP_URL_PATH);
        $query = parse_url($back, PHP_URL_QUERY);
        session(['impersonator_id' => $admin->id, 'impersonator_back' => $path.($query ? '?'.$query : '')]);
    }

    /** Vuelve a la sesión del administrador. Devuelve a dónde volver. */
    public static function stop(): string
    {
        $admin = self::impersonator();
        $back = session('impersonator_back', '/admin');
        session()->forget(['impersonator_id', 'impersonator_back', 'confirmed_at']);
        if ($admin) {
            Auth::login($admin, remember: true);
            session()->regenerate();
        } else {
            Auth::logout();
        }

        return safe_next($back, '/admin');
    }
}
