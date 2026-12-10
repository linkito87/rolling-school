<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\Discount;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Calendar;
use App\Support\Audit;
use Illuminate\Http\Request;

/** Papelera: todo lo que se elimina en el panel se puede recuperar desde aquí. */
class TrashController extends Controller
{
    private const LIMIT = 100;

    public function index()
    {
        $row = fn ($id, string $name, ?string $detail, $when, string $confirm, ?string $href = null, ?string $purge = null) => compact('id', 'name', 'detail', 'when', 'confirm', 'href', 'purge');
        // Solo las clases se pueden eliminar para siempre: se dice antes qué se borra con ellas.
        $purge = function (ClassGroup $g): string {
            $days = $g->sessions_count;

            return ($days ? 'Se borra la clase con '.($days === 1 ? 'su día con registro' : 'sus '.$days.' días con registro').' (asistencia y ausencias de esos días).' : 'Se borra la clase; no tiene ningún día con registro.')
                .' No se puede deshacer ni recuperar. No se envía ningún email.';
        };

        $sections = [
            'alumnos' => ['Alumnos', 'Vuelven al listado tal como estaban: de baja. Si vuelven a clase, reactívalos después desde su ficha.',
                Student::onlyTrashed()->with('guardian')->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Student $s) => $row($s->id, $s->fullName(),
                    $s->guardian?->email, $s->deleted_at, 'Vuelve al listado de alumnos, de baja. No se le cobra nada ni se envía ningún email.'))],
            'clases' => ['Clases', 'Al recuperarlas vuelven a Clases y al calendario, sin alumnos. Son lo único que se puede eliminar para siempre.',
                ClassGroup::onlyTrashed()->with('level')->withCount('sessions')->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (ClassGroup $g) => $row($g->id, $g->label(),
                    implode(' · ', array_filter([$g->active ? null : 'Desactivada', $g->sessions_count ? $g->sessions_count.' '.($g->sessions_count === 1 ? 'día con registro' : 'días con registro') : 'Sin registros'])),
                    $g->deleted_at, 'Vuelve a Clases y al calendario, sin alumnos. No se envía ningún email.', null, $purge($g)))],
            'festivos' => ['Festivos', 'Solo los que aún no han pasado. Al recuperarlos, esos días vuelven a quedarse sin clase.',
                Holiday::onlyTrashed()->where('ends_on', '>=', today()->toDateString())->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Holiday $h) => $row($h->id, $h->name,
                    $h->label(), $h->deleted_at, 'Esos días vuelven a quedarse sin clase. Si alguien tenía reservada una recuperación o una prueba, se le avisa por email.'))],
            'niveles' => ['Niveles', 'Se pueden volver a elegir en alumnos y clases.',
                Level::onlyTrashed()->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Level $l) => $row($l->id, $l->name, null, $l->deleted_at,
                    'Se podrá volver a elegir en alumnos y clases.'))],
            'descuentos' => ['Descuentos', 'Se pueden volver a aplicar a los alumnos.',
                Discount::onlyTrashed()->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Discount $d) => $row($d->id, $d->name, $d->valueLabel(), $d->deleted_at,
                    'Se podrá volver a aplicar. Las cuotas no cambian.'))],
            'avisos' => ['Borradores de avisos', 'Avisos que se descartaron sin enviar. Vuelven a Avisos como borrador.',
                Broadcast::onlyTrashed()->where('status', 'draft')->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Broadcast $b) => $row($b->id, $b->subject,
                    $b->total.' '.($b->total === 1 ? 'cuenta' : 'cuentas'), $b->deleted_at, 'Vuelve a Avisos como borrador. No se envía nada hasta que lo envíes tú.'))],
            'pagos' => ['Pagos anulados', 'Cobros pendientes que se anularon. Al reabrirlos vuelven a estar pendientes de cobro.',
                Payment::where('status', 'void')->with('user', 'items')->latest('updated_at')->limit(self::LIMIT)->get()->map(fn (Payment $p) => $row($p->id,
                    money($p->amount_cents).' · '.$p->user->displayName(), $p->summary(), $p->updated_at,
                    'Vuelve a estar pendiente de cobro en Cuotas. No se cobra ni se envía ningún email: lo cobras o reenvías tú desde el pago.', '/admin/pagos/'.$p->id))],
        ];

        return view('admin.trash', ['title' => 'Papelera', 'sections' => $sections, 'total' => collect($sections)->sum(fn ($s) => $s[2]->count())]);
    }

    public function restore(Request $request, string $type, int $id, Calendar $calendar)
    {
        switch ($type) {
            case 'alumnos':
                $s = Student::onlyTrashed()->findOrFail($id);
                $s->restore();
                Audit::student($s, 'student.restore');

                return redirect('/admin/alumnos/'.$s->id)->with('ok', $s->fullName().' vuelve al listado. Sigue de baja: si vuelve a clase, reactívalo en la pestaña Datos. No se ha enviado ningún email.');
            case 'clases':
                $g = ClassGroup::onlyTrashed()->findOrFail($id);
                $g->restore();
                Audit::log('group.restore', $g->label());

                return redirect('/admin/clases/'.$g->id)->with('ok', 'Clase recuperada, sin alumnos. No se ha enviado ningún email.');
            case 'festivos':
                $h = Holiday::onlyTrashed()->findOrFail($id);
                $calendar->restoreHoliday($h, $request->user());

                return back()->with('ok', 'Festivo «'.$h->name.'» recuperado ('.$h->label().'). Esos días no hay clase.');
            case 'niveles':
                $l = Level::onlyTrashed()->findOrFail($id);
                $l->restore();
                Audit::log('level.restore', $l->name);

                return back()->with('ok', 'Nivel «'.$l->name.'» recuperado.');
            case 'descuentos':
                $d = Discount::onlyTrashed()->findOrFail($id);
                $d->restore();
                Audit::log('discount.restore', $d->label());

                return back()->with('ok', 'Descuento «'.$d->name.'» recuperado.');
            case 'avisos':
                $b = Broadcast::onlyTrashed()->where('status', 'draft')->findOrFail($id);
                $b->restore();
                Audit::log('broadcast.restore', $b->subject);

                return redirect('/admin/avisos/'.$b->id)->with('ok', 'Borrador recuperado. No se ha enviado nada.');
            case 'pagos':
                $p = Payment::where('status', 'void')->findOrFail($id);
                $p->update(['status' => 'pending']);
                Audit::log('payment.reopen', '#'.$p->id, money($p->amount_cents));

                return redirect('/admin/pagos/'.$p->id)->with('ok', 'Pago reabierto: vuelve a estar pendiente de cobro. No se ha cobrado ni enviado ningún email.');
        }
        abort(404);
    }

    /** Elimina para siempre una clase de la Papelera, con todos sus días. Es lo único que no se puede recuperar. */
    public function purge(Request $request, int $id, Calendar $calendar)
    {
        [$ok, $msg] = $calendar->purgeGroup(ClassGroup::onlyTrashed()->findOrFail($id), $request->user());

        return back()->with($ok ? 'ok' : 'error', $msg);
    }
}
