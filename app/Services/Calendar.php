<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\Student;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Support\Audit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Días sin clase: festivos, clases canceladas por la escuela y clases desactivadas.
 *
 * - Festivo: no hay clase, no se puede reservar y no da recuperación.
 * - Cancelación de la escuela (con motivo): se avisa a todos los apuntados y los fijos
 *   reciben una recuperación que no cuenta en su límite mensual.
 * - En ambos casos, las recuperaciones y clases de prueba reservadas ese día se liberan.
 */
class Calendar
{
    public function __construct(private Billing $mail) {}

    /* ---------------- Festivos ---------------- */

    public function addHoliday(string $name, Carbon $from, Carbon $to, User $by): Holiday
    {
        $holiday = Holiday::create(['name' => $name, 'starts_on' => $from, 'ends_on' => $to]);
        $this->applyHoliday($holiday);
        Audit::log('holiday.add', $holiday->label(), $name, $by->id);

        return $holiday;
    }

    /** Recupera un festivo eliminado: sus días (de hoy en adelante) vuelven a quedarse sin clase. */
    public function restoreHoliday(Holiday $holiday, User $by): void
    {
        $holiday->restore();
        Holiday::flush();
        $this->applyHoliday($holiday, today());
        Audit::log('holiday.restore', $holiday->label(), $holiday->name, $by->id);
    }

    private function applyHoliday(Holiday $holiday, ?Carbon $notBefore = null): void
    {
        $from = $notBefore && $notBefore->gt($holiday->starts_on) ? $notBefore : $holiday->starts_on;
        foreach ($this->sessionsBetween($from->copy(), $holiday->ends_on->copy()) as $session) {
            if (! $session->cancelled) {
                // Solo se escribe a quien tenía reservada una recuperación o una prueba ese día.
                $this->notifyReleased($this->switchOff($session, $holiday->name, $holiday), $session, 'Festivo ('.$holiday->name.')');
            }
        }
    }

    public function removeHoliday(Holiday $holiday, User $by): void
    {
        foreach (ClassSession::where('holiday_id', $holiday->id)->get() as $session) {
            $session->update(['cancelled' => false, 'cancel_reason' => null, 'cancelled_at' => null, 'holiday_id' => null]);
        }
        Audit::log('holiday.remove', $holiday->label(), $holiday->name, $by->id);
        $holiday->delete();
    }

    /* ---------------- Cancelar una clase concreta ---------------- */

    /** @return array{0: bool, 1: string} */
    public function cancelSession(ClassSession $session, string $reason, User $by): array
    {
        if ($session->cancelled) {
            return [false, 'Esta clase ya estaba cancelada.'];
        }
        $session->loadMissing('group.level');
        $until = $session->date->copy()->addMonths(config('school.recovery_months'));
        $notified = $this->switchOff($session, $reason, null);

        // Los fijos que no habían avisado reciben una recuperación (no cuenta en su límite).
        $absent = $session->absences()->pluck('student_id')->all();
        $regulars = $session->group->activeStudents()->with('guardian')->get();
        foreach ($regulars as $student) {
            if (! in_array($student->id, $absent, true)) {
                Absence::create(['student_id' => $student->id, 'class_session_id' => $session->id, 'recover_until' => $until, 'by_school' => true]);
            }
            $this->send($student->guardian, 'Clase cancelada: '.$session->label(), [
                'Hemos tenido que cancelar la clase de '.$student->first_name.' del '.$session->label().' ('.modality_label($session->group->modality).').',
                'Motivo: '.$reason,
                'No cuenta como falta: puedes recuperarla en otra clase hasta el '.fmt_date($until).'. Elige cuándo desde la app.',
            ], url('/app/clases'), 'Elegir recuperación');
        }
        $this->notifyReleased($notified, $session, $reason);
        Audit::log('session.cancel', $session->group->label().' · '.fmt_date($session->date), $reason, $by->id);

        return [true, 'Clase del '.fmt_date($session->date).' cancelada. Se ha avisado a '.($regulars->count() + count($notified)).' '.(($regulars->count() + count($notified)) === 1 ? 'persona' : 'personas').'.'];
    }

    /** @return array{0: bool, 1: string} */
    public function restoreSession(ClassSession $session, User $by): array
    {
        if (! $session->cancelled) {
            return [false, 'Esta clase no está cancelada.'];
        }
        if ($session->holiday_id) {
            return [false, 'Es un festivo: quítalo desde el Calendario.'];
        }
        // Las recuperaciones que la escuela regaló y aún no se han usado se retiran.
        Absence::where('class_session_id', $session->id)->where('by_school', true)->whereNull('recovery_session_id')->delete();
        $session->update(['cancelled' => false, 'cancel_reason' => null, 'cancelled_at' => null]);
        $session->loadMissing('group.level');
        Audit::log('session.restore', $session->group->label().' · '.fmt_date($session->date), null, $by->id);

        return [true, 'Clase del '.fmt_date($session->date).' reactivada. Las recuperaciones y pruebas que se liberaron no vuelven solas.'];
    }

    /* ---------------- Desactivar una clase semanal ---------------- */

    public function disableGroup(ClassGroup $group, string $reason, User $by): int
    {
        $group->update(['active' => false, 'inactive_reason' => $reason]);
        $students = $group->activeStudents()->with('guardian')->get();
        foreach ($students as $student) {
            $this->send($student->guardian, 'Cambio en tu clase de '.$group->label(), [
                'La clase de '.$student->first_name.' de los '.mb_strtolower($group->label()).' queda sin actividad por ahora.',
                'Motivo: '.$reason,
                'Te escribiremos para ofrecerte otro horario. Si tienes dudas, responde a este email.',
            ]);
        }
        // Las reservas futuras en esa clase (recuperaciones y pruebas) se liberan.
        $this->releaseFuture($group, $reason);
        Audit::log('group.disable', $group->label(), $reason, $by->id);

        return $students->count();
    }

    public function enableGroup(ClassGroup $group, User $by): void
    {
        $group->update(['active' => true, 'inactive_reason' => null]);
        Audit::log('group.enable', $group->label(), null, $by->id);
    }

    /* ---------------- Eliminar una clase semanal ---------------- */

    /**
     * Manda la clase a la Papelera: deja de verse en el calendario y en las apps. Las recuperaciones y pruebas
     * reservadas en sus días futuros se liberan y se avisa a esas familias. Devuelve cuántas reservas se han liberado.
     */
    public function removeGroup(ClassGroup $group, User $by): int
    {
        $group->loadMissing('level');
        $released = $this->releaseFuture($group, 'Esta clase deja de impartirse');
        $group->delete();
        Audit::log('group.remove', $group->label(), $released ? $released.' '.($released === 1 ? 'reserva liberada' : 'reservas liberadas') : null, $by->id);

        return $released;
    }

    /**
     * Lo que se borraría al eliminar la clase para siempre.
     *
     * @return array{days:int, attendances:int, students:int, pending:int, pending_until:?Carbon}
     */
    public function purgeSummary(ClassGroup $group): array
    {
        $ids = ClassSession::where('class_group_id', $group->id)->pluck('id');
        $pending = Absence::whereIn('class_session_id', $ids)->whereNull('recovery_session_id')->whereDate('recover_until', '>=', today());
        $until = (clone $pending)->max('recover_until');

        return [
            'days' => $ids->count(), 'attendances' => Attendance::whereIn('class_session_id', $ids)->count(),
            'students' => $group->students()->count(), 'pending' => (clone $pending)->count(), 'pending_until' => $until ? Carbon::parse($until) : null,
        ];
    }

    /**
     * Elimina para siempre una clase que está en la Papelera, con todos sus días (asistencia y ausencias de esos días).
     * No se hace si alguna familia aún puede recuperar una clase suya: no se le quita lo que se le debe.
     *
     * @return array{0: bool, 1: string}
     */
    public function purgeGroup(ClassGroup $group, User $by): array
    {
        $group->loadMissing('level');
        $sum = $this->purgeSummary($group);
        if ($sum['students']) {
            return [false, 'Esta clase todavía tiene alumnos: recupérala, pásalos a otra clase y vuelve a eliminarla.'];
        }
        if ($sum['pending']) {
            return [false, 'Todavía hay '.$sum['pending'].' '.($sum['pending'] === 1 ? 'clase de este horario que una familia puede recuperar' : 'clases de este horario que las familias pueden recuperar')
                .' hasta el '.fmt_date($sum['pending_until']).'. Hasta entonces se queda en la Papelera, donde no molesta.'];
        }
        $label = $group->label();
        $this->releaseFuture($group, 'Esta clase deja de impartirse');
        DB::transaction(function () use ($group) {
            $ids = ClassSession::where('class_group_id', $group->id)->pluck('id');
            Student::whereIn('trial_session_id', $ids)->update(['trial_session_id' => null]);
            // Quien recuperó aquí una clase de otro horario ya la disfrutó: no vuelve a tenerla pendiente.
            Absence::whereIn('recovery_session_id', $ids)->whereDate('recover_until', '>=', today())->update(['recover_until' => today()->subDay()->toDateString()]);
            Absence::whereIn('recovery_session_id', $ids)->update(['recovery_session_id' => null]);
            Absence::whereIn('class_session_id', $ids)->delete();
            Attendance::whereIn('class_session_id', $ids)->delete();
            ClassSession::whereIn('id', $ids)->delete();
            WaitlistEntry::withTrashed()->where('class_group_id', $group->id)->forceDelete();
            $group->students()->detach();
            $group->forceDelete();
        });
        Audit::log('group.purge', $label, $sum['days'] ? $sum['days'].' '.($sum['days'] === 1 ? 'día con registro' : 'días con registro') : 'Sin registros', $by->id);

        return [true, 'Clase eliminada para siempre: '.$label.($sum['days'] ? ', con sus '.$sum['days'].' '.($sum['days'] === 1 ? 'día' : 'días').' con registro' : '').'. No se ha enviado ningún email.'];
    }

    /** Libera (y avisa) las recuperaciones y pruebas reservadas en los días futuros de la clase. */
    private function releaseFuture(ClassGroup $group, string $reason): int
    {
        $n = 0;
        foreach (ClassSession::where('class_group_id', $group->id)->where('date', '>=', today()->toDateString())->get() as $session) {
            $session->setRelation('group', $group);
            $released = $this->release($session);
            $this->notifyReleased($released, $session, $reason);
            $n += count($released);
        }

        return $n;
    }

    /* ---------------- Internos ---------------- */

    /** Sesiones de todas las clases activas entre dos fechas (se crean si hace falta). @return ClassSession[] */
    private function sessionsBetween(Carbon $from, Carbon $to): array
    {
        $out = [];
        foreach (ClassGroup::where('active', true)->with('level')->get() as $group) {
            foreach ($group->datesBetween($from, $to) as $date) {
                $session = ClassSession::firstOrCreate(['class_group_id' => $group->id, 'date' => $date->toDateString()]);
                $session->setRelation('group', $group);
                $out[] = $session;
            }
        }

        return $out;
    }

    /**
     * Marca la sesión sin clase y libera lo reservado en ella.
     * En un festivo, los avisos de ausencia sin usar de ese día se retiran (no hay clase que recuperar).
     *
     * @return array<int, array{student: Student, kind: string}>
     */
    private function switchOff(ClassSession $session, string $reason, ?Holiday $holiday): array
    {
        return DB::transaction(function () use ($session, $reason, $holiday) {
            $session->update(['cancelled' => true, 'cancel_reason' => $reason, 'cancelled_at' => now(), 'holiday_id' => $holiday?->id]);
            if ($holiday) {
                Absence::where('class_session_id', $session->id)->whereNull('recovery_session_id')->delete();
            }

            return $this->release($session);
        });
    }

    /** Libera recuperaciones y pruebas reservadas en la sesión. */
    private function release(ClassSession $session): array
    {
        $out = [];
        foreach ($session->recoveries()->with('student.guardian')->get() as $absence) {
            $absence->update(['recovery_session_id' => null]);
            $out[] = ['student' => $absence->student, 'kind' => 'recovery'];
        }
        foreach (Student::where('trial_session_id', $session->id)->with('guardian')->get() as $student) {
            $student->update(['trial_session_id' => null]);
            $out[] = ['student' => $student, 'kind' => 'trial'];
        }

        return $out;
    }

    private function send(?User $to, string $title, array $lines, ?string $url = null, ?string $cta = null): void
    {
        if ($to) {
            $this->mail->notify($to, $title, $lines, $url, $cta);
        }
    }

    private function notifyReleased(array $released, ClassSession $session, string $reason): void
    {
        foreach ($released as $r) {
            $s = $r['student'];
            $lines = $r['kind'] === 'trial'
                ? ['La clase de prueba de '.$s->first_name.' del '.$session->label().' no se puede hacer.', 'Motivo: '.$reason, 'Te escribimos enseguida con otra fecha.']
                : ['La recuperación de '.$s->first_name.' del '.$session->label().' queda anulada porque no hay clase.', 'Motivo: '.$reason, 'No pierdes nada: puedes elegir otra clase para recuperar desde la app.'];
            $this->send($s->guardian, 'Sin clase el '.fmt_date($session->date), $lines,
                $r['kind'] === 'trial' ? null : url('/app/clases'), $r['kind'] === 'trial' ? null : 'Elegir otra clase');
        }
    }
}
