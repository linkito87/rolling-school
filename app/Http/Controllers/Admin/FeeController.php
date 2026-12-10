<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Alerts;
use App\Services\Broadcaster;
use App\Support\Xlsx;
use Illuminate\Http\Request;

/** Vista rápida de cuotas: sin procesar, abiertas (pendientes o rechazadas) y próximo cobro. */
class FeeController extends Controller
{
    public function index(Request $request)
    {
        $next = Alerts::nextBillingDay();
        $unprocessed = Alerts::unprocessed()->with('student.guardian')->orderBy('next_charge_on')->get();
        $open = Payment::whereIn('status', ['pending', 'failed'])->with('user', 'items')
            ->when($request->query('tipo'), fn ($q, $v) => $q->where('kind', $v))
            ->orderByRaw("case when status = 'failed' then 0 else 1 end")->latest('id')->get();
        $upcoming = Subscription::where('status', 'active')->whereNotNull('next_charge_on')
            ->whereDate('next_charge_on', '>=', today())->whereDate('next_charge_on', '<=', $next)
            ->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with('student.guardian')->get()
            ->sortBy(fn ($s) => [$s->billing_mode === 'manual' ? 1 : ($s->student->guardian->hasCard() ? 2 : 0), mb_strtolower($s->student->fullName())])->values();

        if ($request->query('export') === 'xlsx') {
            $rows = [];
            foreach ($unprocessed as $s) {
                $rows[] = ['tipo' => 'Sin procesar', 'fecha' => $s->next_charge_on, 'titular' => $s->student->guardian->displayName(),
                    'email' => $s->student->guardian->email, 'concepto' => $s->student->fullName().' · '.$s->planLabel(),
                    'estado' => 'Día de cobro pasado', 'tarjeta' => $s->student->guardian->hasCard(), 'importe_eur' => $s->amount_cents / 100];
            }
            foreach ($open as $p) {
                $rows[] = ['tipo' => Payment::KINDS[$p->kind] ?? $p->kind, 'fecha' => $p->created_at, 'titular' => $p->user->displayName(),
                    'email' => $p->user->email, 'concepto' => $p->summary(), 'estado' => $p->statusLabel().($p->failure_message ? ': '.$p->failure_message : ''),
                    'tarjeta' => $p->user->hasCard(), 'importe_eur' => $p->amount_cents / 100];
            }
            foreach ($upcoming as $s) {
                $rows[] = ['tipo' => 'Próximo cobro', 'fecha' => $s->next_charge_on, 'titular' => $s->student->guardian->displayName(),
                    'email' => $s->student->guardian->email, 'concepto' => $s->student->fullName().' · '.$s->planLabel(),
                    'estado' => 'Programado', 'tarjeta' => $s->student->guardian->hasCard(), 'importe_eur' => $s->amount_cents / 100];
            }

            return Xlsx::download('cuotas', ['tipo' => 'Situación', 'fecha' => 'Fecha', 'titular' => 'Cuenta', 'email' => 'Email',
                'concepto' => 'Concepto', 'estado' => 'Estado', 'tarjeta' => 'Tarjeta guardada', 'importe_eur' => 'Importe'], $rows);
        }

        return view('admin.fees', [
            'title' => 'Cuotas', 'next' => $next, 'unprocessed' => $unprocessed, 'open' => $open, 'upcoming' => $upcoming,
            'alerts' => Alerts::all(),
        ]);
    }

    /** Prepara (sin enviar) el aviso para quienes tienen cuota en el próximo cobro y no han guardado la tarjeta. */
    public function cardNotice(Request $request, Broadcaster $broadcaster)
    {
        $next = Alerts::nextBillingDay();
        $ids = Subscription::where('status', 'active')->where('billing_mode', 'card')->whereNotNull('next_charge_on')
            ->whereDate('next_charge_on', '<=', $next)->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled'))
            ->with('student')->get()->pluck('student.guardian_id')->unique();
        $b = $broadcaster->cardDraft(User::whereKey($ids)->orderBy('name')->get(), 'Cobro del '.fmt_date($next).': cuentas sin tarjeta', $request->user());
        if ($b->total === 0) {
            $b->forceDelete();

            return back()->with('ok', 'Todas las cuentas del próximo cobro tienen tarjeta guardada.');
        }

        return redirect('/admin/avisos/'.$b->id)->with('ok', 'Aviso preparado para '.$b->total.' '.($b->total === 1 ? 'cuenta' : 'cuentas').'. Revísalo: todavía no se ha enviado nada.');
    }
}
