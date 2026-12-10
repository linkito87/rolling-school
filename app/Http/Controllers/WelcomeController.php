<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireConfirmed;
use App\Services\Billing;
use App\Support\Welcome;
use Illuminate\Http\Request;

/** Bienvenida a la app de familias: presenta la app, pide aceptar las condiciones y ofrece guardar la tarjeta. */
class WelcomeController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $steps = Welcome::steps($user);
        if (! $steps) {
            return $this->finish($request);
        }
        $plan = Welcome::plan($user);
        $step = $steps[0];
        $students = $user->students()->where('status', '!=', 'cancelled')->with('subscription')->get();
        $debt = $user->payments()->where('status', 'failed')->sum('amount_cents');
        $next = $students->map->subscription->filter(fn ($s) => $s && $s->next_charge_on && $s->status === 'active')->sortBy('next_charge_on')->first();

        return view('member.welcome', [
            'title' => 'Te damos la bienvenida', 'user' => $user, 'step' => $step, 'plan' => $plan, 'position' => array_search($step, $plan, true) + 1,
            'last' => count($steps) === 1, 'students' => $students, 'renew' => $user->terms_version !== null, 'first' => ! $user->welcomed_at,
            'debt' => (int) $debt, 'next' => $next, 'locked' => ! RequireConfirmed::isFresh(),
            'bare' => true, 'stripeJs' => $step === 'tarjeta' && Billing::stripeConfigured(),
        ]);
    }

    /** «Continuar» en la presentación de la app y «Ahora no» en la tarjeta. */
    public function advance(Request $request, string $step)
    {
        abort_unless(in_array($step, ['app', 'tarjeta'], true), 404);
        Welcome::markDone($step);

        return redirect('/app/bienvenida');
    }

    private function finish(Request $request)
    {
        $user = $request->user();
        $was = ! $user->welcomed_at;
        Welcome::finish($user);
        $to = redirect(safe_next(session()->pull('terms_next'), '/app'));

        return $was ? $to->with('ok', $user->hasCard() || ! Welcome::needsCard($user) ? 'Todo listo. Esta es tu app.' : 'Todo listo. Cuando quieras, puedes guardar tu tarjeta en Mi cuenta.') : $to;
    }
}
