<?php

namespace App\Support;

use App\Models\User;
use App\Services\Billing;

/**
 * Bienvenida a la app de familias. Pasos, en este orden y solo los que hagan falta:
 *  - app: qué se puede hacer en la app (la primera vez);
 *  - condiciones: leer y aceptar las condiciones de la escuela (obligatorio si hay una versión sin aceptar);
 *  - tarjeta: guardar la tarjeta para las cuotas (se puede dejar para más tarde; no se cobra nada si no hay deuda).
 * Lo ya hecho en esta visita se apunta en la sesión; al terminar se marca la cuenta como bienvenida.
 */
class Welcome
{
    public const STEPS = ['app', 'condiciones', 'tarjeta'];

    public static function termsPending(User $user): bool
    {
        return $user->students()->exists() && Terms::pending($user);
    }

    /** La cuenta tiene que pasar por la bienvenida antes de usar la app. */
    public static function pending(User $user): bool
    {
        return $user->students()->exists() && (! $user->welcomed_at || Terms::pending($user));
    }

    /** Le vendría bien guardar una tarjeta: tiene alguna cuota viva y ninguna tarjeta. */
    public static function needsCard(User $user): bool
    {
        return Billing::stripeConfigured() && ! $user->hasCard()
            && $user->students()->where('status', '!=', 'cancelled')->whereHas('subscription', fn ($q) => $q->where('status', '!=', 'cancelled')->whereNull('ends_on'))->exists();
    }

    /** Pasos que le quedan por hacer. */
    public static function steps(User $user): array
    {
        $done = (array) session('welcome.done', []);
        $first = ! $user->welcomed_at;

        return array_values(array_filter([
            $first && ! in_array('app', $done, true) ? 'app' : null,
            static::termsPending($user) ? 'condiciones' : null,
            $first && static::needsCard($user) && ! in_array('tarjeta', $done, true) ? 'tarjeta' : null,
        ]));
    }

    /** Todos los pasos de esta bienvenida, hechos o no, para enseñar «Paso 2 de 3». */
    public static function plan(User $user): array
    {
        $plan = array_values(array_unique(array_merge((array) session('welcome.plan', []), static::steps($user))));
        usort($plan, fn ($a, $b) => array_search($a, self::STEPS, true) <=> array_search($b, self::STEPS, true));
        session(['welcome.plan' => $plan]);

        return $plan;
    }

    public static function markDone(string $step): void
    {
        session(['welcome.done' => array_values(array_unique(array_merge((array) session('welcome.done', []), [$step])))]);
    }

    public static function finish(User $user): void
    {
        if (! $user->welcomed_at) {
            $user->forceFill(['welcomed_at' => now()])->save();
        }
        session()->forget(['welcome.done', 'welcome.plan']);
    }
}
