<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Absence;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Discount;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\WaitlistEntry;
use App\Services\Calendar;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Papelera: todo lo que se elimina en el panel se puede recuperar desde aquí, o eliminar para siempre. */
class TrashController extends Controller
{
    private const LIMIT = 100;

    public function index()
    {
        $row = fn ($id, string $name, ?string $detail, $when, string $confirm, ?string $href = null, array $purge = [true, '']) => compact('id', 'name', 'detail', 'when', 'confirm', 'href')
            + ['purge' => $purge[0] ? $purge[1] : null, 'blocked' => $purge[0] ? null : $purge[1], 'blockedLink' => $purge[2] ?? null];

        $students = Student::onlyTrashed()->with('guardian')->withCount('attendances')->latest('deleted_at')->limit(self::LIMIT)->get();
        $owing = $this->studentsWithOpenPayments($students->pluck('id')->all());

        $sections = [
            'alumnos' => ['Alumnos', 'Vuelven al listado tal como estaban: de baja. Si vuelven a clase, reactívalos después desde su ficha.',
                $students->map(fn (Student $s) => $row($s->id, $s->fullName(),
                    $s->guardian?->email, $s->deleted_at, 'Vuelve al listado de alumnos, de baja. No se le cobra nada ni se envía ningún email.', null,
                    $this->studentPurge($s, (int) ($owing[$s->id] ?? 0), (int) $s->attendances_count)))],
            'clases' => ['Clases', 'Al recuperarlas vuelven a Clases y al calendario, sin alumnos.',
                ClassGroup::onlyTrashed()->with('level')->withCount('sessions')->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (ClassGroup $g) => $row($g->id, $g->label(),
                    implode(' · ', array_filter([$g->active ? null : 'Desactivada', $g->sessions_count ? $g->sessions_count.' '.($g->sessions_count === 1 ? 'día con registro' : 'días con registro') : 'Sin registros'])),
                    $g->deleted_at, 'Vuelve a Clases y al calendario, sin alumnos. No se envía ningún email.', null, $this->groupPurge($g)))],
            'festivos' => ['Festivos', 'Solo los que aún no han pasado. Al recuperarlos, esos días vuelven a quedarse sin clase.',
                Holiday::onlyTrashed()->where('ends_on', '>=', today()->toDateString())->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Holiday $h) => $row($h->id, $h->name,
                    $h->label(), $h->deleted_at, 'Esos días vuelven a quedarse sin clase. Si alguien tenía reservada una recuperación o una prueba, se le avisa por email.', null,
                    [true, 'Se borra el festivo. Las clases de esos días siguen como están: con clase.'.self::FOREVER]))],
            'niveles' => ['Niveles', 'Se pueden volver a elegir en alumnos y clases.',
                Level::onlyTrashed()->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Level $l) => $row($l->id, $l->name, ($use = $this->levelUse($l)) ? 'Lo tienen '.$use : 'No lo tiene nadie', $l->deleted_at,
                    'Se podrá volver a elegir en alumnos y clases.', null, $this->levelPurge($l)))],
            'descuentos' => ['Descuentos', 'Se pueden volver a aplicar a los alumnos.',
                Discount::onlyTrashed()->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Discount $d) => $row($d->id, $d->name, $d->valueLabel(), $d->deleted_at,
                    'Se podrá volver a aplicar. Las cuotas no cambian.', null, $this->discountPurge($d)))],
            'avisos' => ['Borradores de avisos', 'Avisos que se descartaron sin enviar. Vuelven a Avisos como borrador.',
                Broadcast::onlyTrashed()->where('status', 'draft')->latest('deleted_at')->limit(self::LIMIT)->get()->map(fn (Broadcast $b) => $row($b->id, $b->subject,
                    $b->total.' '.($b->total === 1 ? 'cuenta' : 'cuentas'), $b->deleted_at, 'Vuelve a Avisos como borrador. No se envía nada hasta que lo envíes tú.', null,
                    [true, 'Se borra el borrador con su texto y su lista de cuentas. No se había enviado nada.'.self::FOREVER]))],
            'pagos' => ['Pagos anulados', 'Cobros pendientes que se anularon. Al reabrirlos vuelven a estar pendientes de cobro.',
                Payment::where('status', 'void')->with('user', 'items')->latest('updated_at')->limit(self::LIMIT)->get()->map(fn (Payment $p) => $row($p->id,
                    money($p->amount_cents).' · '.$p->user->displayName(), $p->summary(), $p->updated_at,
                    'Vuelve a estar pendiente de cobro en Cuotas. No se cobra ni se envía ningún email: lo cobras o reenvías tú desde el pago.', '/admin/pagos/'.$p->id, $this->paymentPurge($p)))],
        ];

        return view('admin.trash', ['title' => 'Papelera', 'sections' => $sections, 'total' => collect($sections)->sum(fn ($s) => $s[2]->count())]);
    }

    /*
     * Eliminar para siempre. Cada tipo devuelve [se puede, texto]: lo que se pierde (para la confirmación)
     * o por qué todavía no se puede. Nunca se toca un pago cobrado ni se cambia la cuota de alguien en alta.
     */

    private const FOREVER = ' No se puede deshacer ni recuperar. No se envía ningún email.';

    /** Cuántos cobros pendientes o fallidos tiene cada alumno. @return array<int, int> */
    private function studentsWithOpenPayments(array $ids): array
    {
        return $ids ? DB::table('payment_items')->join('payments', 'payments.id', '=', 'payment_items.payment_id')
            ->whereIn('payments.status', ['pending', 'failed'])->whereIn('payment_items.student_id', $ids)
            ->selectRaw('payment_items.student_id as sid, count(distinct payments.id) as n')->groupBy('payment_items.student_id')->pluck('n', 'sid')->all() : [];
    }

    private function studentPurge(Student $s, int $owing, int $attended): array
    {
        if ($owing) {
            return [false, 'No se puede eliminar para siempre: tiene '.($owing === 1 ? 'un cobro pendiente' : $owing.' cobros pendientes').'. Cóbralo o anúlalo antes.'];
        }

        return [true, 'Se borran su ficha, sus clases fijas, su cuota'.($attended ? ', su asistencia ('.$attended.' '.($attended === 1 ? 'día' : 'días').')' : '')
            .' y sus avisos de ausencia. Los pagos y recibos de su cuenta se conservan, y lo que se hizo con su ficha sigue en Actividad.'.self::FOREVER];
    }

    private function groupPurge(ClassGroup $g): array
    {
        $days = (int) $g->sessions_count;

        return [true, ($days ? 'Se borra la clase con '.($days === 1 ? 'su día con registro' : 'sus '.$days.' días con registro').' (asistencia y ausencias de esos días).' : 'Se borra la clase; no tiene ningún día con registro.').self::FOREVER];
    }

    /** Quién sigue teniendo puesto un nivel eliminado: «3 alumnos y 1 clase». */
    private function levelUse(Level $l): string
    {
        $students = Student::withTrashed()->where('level_id', $l->id)->count();
        $groups = ClassGroup::withTrashed()->where('level_id', $l->id)->count();

        return collect([$students ? $students.' '.($students === 1 ? 'alumno' : 'alumnos') : null, $groups ? $groups.' '.($groups === 1 ? 'clase' : 'clases') : null])->filter()->join(' y ');
    }

    private function levelPurge(Level $l): array
    {
        $use = $this->levelUse($l);

        return [true, ($use ? 'Lo tenían '.$use.': se quedan sin nivel (se les puede poner otro).' : 'No lo tiene ningún alumno ni ninguna clase.').self::FOREVER];
    }

    private function discountPurge(Discount $d): array
    {
        $kept = Subscription::where('discount_id', $d->id)->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled'))->count();
        if ($kept) {
            return [false, 'No se puede eliminar para siempre: lo '.($kept === 1 ? 'conserva 1 alumno' : 'conservan '.$kept.' alumnos').' en alta. Quítaselo antes y su cuota vuelve a la tarifa.',
                ['/admin/alumnos?descuento='.$d->id, $kept === 1 ? 'Ver quién' : 'Ver quiénes']];
        }
        $gone = Subscription::where('discount_id', $d->id)->count();

        return [true, 'Se borra el descuento. No lo tiene nadie en alta'.($gone ? '; a '.($gone === 1 ? '1 alumno de baja se le quita' : $gone.' alumnos de baja se les quita') : '').'. Los pagos ya hechos no cambian.'.self::FOREVER];
    }

    private function paymentPurge(Payment $p): array
    {
        if ($p->number || $p->paid_at || $p->refunded_cents) {
            return [false, 'No se puede eliminar para siempre: este pago llegó a cobrarse.'];
        }

        return [true, 'Se borra este cobro anulado de '.money($p->amount_cents).', que nunca llegó a cobrarse. La cuota del alumno no cambia.'.self::FOREVER];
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
                // Si mientras tanto otro descuento ha cogido su código, vuelve sin él: solo lo asigna el equipo.
                $taken = ! $d->isManual() && Discount::where('code', $d->code)->exists() ? $d->code : null;
                $d->restore();
                $taken && $d->update(['code' => null, 'max_uses' => null]);
                Audit::log('discount.restore', $d->label());

                return back()->with('ok', 'Descuento «'.$d->name.'» recuperado.'.($taken ? ' Vuelve sin su código '.$taken.', que ahora usa otro descuento: de momento solo lo asigna el equipo. Ponle otro código en Tarifas y condiciones.' : ''));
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

    /** Elimina para siempre algo que ya está en la Papelera. Se dice antes qué se pierde y queda en Actividad. */
    public function purge(Request $request, string $type, int $id, Calendar $calendar)
    {
        $refuse = fn (array $check) => $check[0] ? null : back()->with('error', $check[1]);
        switch ($type) {
            case 'clases':
                [$ok, $msg] = $calendar->purgeGroup(ClassGroup::onlyTrashed()->findOrFail($id), $request->user());

                return back()->with($ok ? 'ok' : 'error', $msg);
            case 'alumnos':
                $s = Student::onlyTrashed()->with('guardian')->findOrFail($id);
                if ($no = $refuse($this->studentPurge($s, (int) ($this->studentsWithOpenPayments([$s->id])[$s->id] ?? 0), 0))) {
                    return $no;
                }
                $name = $s->fullName();
                $account = $s->guardian?->email;
                DB::transaction(function () use ($s) {
                    // Lo que se hizo con su ficha sigue en Actividad, sin enlazar a una ficha que ya no existe.
                    AuditLog::where('student_id', $s->id)->update(['student_id' => null]);
                    PaymentItem::where('student_id', $s->id)->update(['student_id' => null]);
                    WaitlistEntry::withTrashed()->where('student_id', $s->id)->forceDelete();
                    Attendance::where('student_id', $s->id)->delete();
                    Absence::where('student_id', $s->id)->delete();
                    Subscription::where('student_id', $s->id)->delete();
                    $s->groups()->detach();
                    $s->forceDelete();
                });
                Audit::log('student.purge', $name, $account ? 'Cuenta '.$account : null);

                return back()->with('ok', $name.' eliminado para siempre.'.($account ? ' Los pagos y recibos de la cuenta '.$account.' se conservan.' : '').' No se ha enviado ningún email.');
            case 'festivos':
                $h = Holiday::onlyTrashed()->findOrFail($id);
                $label = $h->name.' ('.$h->label().')';
                ClassSession::where('holiday_id', $h->id)->update(['holiday_id' => null]);
                $h->forceDelete();
                Audit::log('holiday.purge', $label);

                return back()->with('ok', 'Festivo «'.$h->name.'» eliminado para siempre. No se ha enviado ningún email.');
            case 'niveles':
                $l = Level::onlyTrashed()->findOrFail($id);
                $use = $this->levelUse($l);
                DB::transaction(function () use ($l) {
                    Student::withTrashed()->where('level_id', $l->id)->update(['level_id' => null]);
                    ClassGroup::withTrashed()->where('level_id', $l->id)->update(['level_id' => null]);
                    $l->forceDelete();
                });
                Audit::log('level.purge', $l->name, $use ? 'Lo tenían '.$use : null);

                return back()->with('ok', 'Nivel «'.$l->name.'» eliminado para siempre.'.($use ? ' '.ucfirst($use).' se '.(preg_match('/^1 \S+$/', $use) ? 'queda' : 'quedan').' sin nivel.' : '').' No se ha enviado ningún email.');
            case 'descuentos':
                $d = Discount::onlyTrashed()->findOrFail($id);
                if ($no = $refuse($this->discountPurge($d))) {
                    return $no;
                }
                $label = $d->label();
                DB::transaction(function () use ($d) {
                    // Solo quedan alumnos de baja: su cuota vuelve a la tarifa, sin descuento.
                    Subscription::where('discount_id', $d->id)->get()->each(fn (Subscription $sub) => $sub->setDiscount(null));
                    $d->forceDelete();
                });
                Audit::log('discount.purge', $label);

                return back()->with('ok', 'Descuento «'.$d->name.'» eliminado para siempre. Los pagos ya hechos no cambian. No se ha enviado ningún email.');
            case 'avisos':
                $b = Broadcast::onlyTrashed()->where('status', 'draft')->findOrFail($id);
                DB::transaction(function () use ($b) {
                    $b->recipients()->delete();
                    $b->forceDelete();
                });
                Audit::log('broadcast.purge', $b->subject);

                return back()->with('ok', 'Borrador «'.$b->subject.'» eliminado para siempre. No se ha enviado nada.');
            case 'pagos':
                $p = Payment::where('status', 'void')->with('user')->findOrFail($id);
                if ($no = $refuse($this->paymentPurge($p))) {
                    return $no;
                }
                Audit::log('payment.purge', '#'.$p->id, money($p->amount_cents).' · '.$p->user->displayName());
                DB::transaction(function () use ($p) {
                    $p->items()->delete();
                    $p->delete();
                });

                return back()->with('ok', 'Cobro anulado de '.money($p->amount_cents).' eliminado para siempre. No se ha cobrado ni enviado ningún email.');
        }
        abort(404);
    }
}
