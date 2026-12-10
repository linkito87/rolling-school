<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Carbon;

/** Reglas de clases: avisos de ausencia, recuperaciones y pase de lista. */
class Agenda
{
    /** ¿Se puede todavía avisar/cambiar esta clase? (antelación mínima) */
    public function isChangeable(ClassSession $session): bool
    {
        return now()->lt($session->startsAt()->subHours(config('school.cancel_notice_hours')));
    }

    /** Lo mismo para una clase y una fecha, sin necesidad de que exista el registro de ese día. */
    public function isChangeableAt(ClassGroup $group, Carbon $date): bool
    {
        return now()->lt(Carbon::parse($date->toDateString().' '.$group->starts_at)->subHours(config('school.cancel_notice_hours')));
    }

    /** @return array{0: bool, 1: string} */
    public function cancel(Student $student, ClassSession $session): array
    {
        if ($student->status !== 'active' || ! $student->groups()->whereKey($session->class_group_id)->exists()) {
            return [false, 'Esta clase no es una de tus clases fijas.'];
        }
        if ($session->cancelled) {
            return [false, 'Esta clase ya está cancelada por la escuela.'];
        }
        if (! $this->isChangeable($session)) {
            return [false, 'Solo puedes avisar hasta '.config('school.cancel_notice_hours').' h antes de la clase.'];
        }
        if (Absence::where('student_id', $student->id)->where('class_session_id', $session->id)->exists()) {
            return [false, 'Ya habías avisado de esta clase.'];
        }
        $limit = config('school.cancel_limit_per_month');
        if ($student->absencesInMonth(now()) >= $limit) {
            return [false, 'Ya has cancelado '.$limit.' clases este mes, que es el máximo.'];
        }
        Absence::create([
            'student_id' => $student->id, 'class_session_id' => $session->id,
            'recover_until' => today()->addMonths(config('school.recovery_months')),
        ]);

        return [true, 'Clase cancelada. Puedes recuperarla hasta el '.fmt_date(today()->addMonths(config('school.recovery_months'))).'.'];
    }

    /** Deshacer un aviso (si aún no se ha usado para recuperar y hay tiempo). */
    public function undoCancel(Absence $absence): array
    {
        if ($absence->recovery_session_id) {
            return [false, 'Ya has usado esta clase para una recuperación: anula primero la recuperación.'];
        }
        if (! $this->isChangeable($absence->session)) {
            return [false, 'Ya no se puede cambiar esta clase.'];
        }
        $absence->delete();

        return [true, '¡Genial! Te esperamos en clase.'];
    }

    /**
     * Clases en las que el alumno puede recuperar, hasta $until. Las fechas en las que aún no ha pasado nada
     * no tienen registro: se devuelven sin guardar y el registro se crea al reservar.
     *
     * @return ClassSession[]
     */
    public function recoveryOptions(Student $student, Carbon $until, ?string $modality = null): array
    {
        $own = $student->groups()->pluck('class_groups.id')->all();
        $groups = ClassGroup::where('active', true)->whereNotIn('id', $own)
            ->when($modality, fn ($q) => $q->where('modality', $modality))
            ->with('level')->get();
        $taken = $student->absences()->whereNotNull('recovery_session_id')->pluck('recovery_session_id')->all();
        $out = [];
        foreach ($groups as $group) {
            foreach ($group->datesBetween(today(), $until) as $date) {
                $session = ClassSession::findFor($group->id, $date) ?? new ClassSession(['class_group_id' => $group->id, 'date' => $date]);
                $session->setRelation('group', $group);
                if ($session->cancelled || ($session->exists && in_array($session->id, $taken, true)) || ! $this->isChangeable($session) || $session->freeSpots() < 1) {
                    continue;
                }
                $out[] = $session;
            }
        }
        usort($out, fn ($a, $b) => [$a->date->timestamp, $a->group->starts_at] <=> [$b->date->timestamp, $b->group->starts_at]);

        return $out;
    }

    public function bookRecovery(Absence $absence, ClassSession $session): array
    {
        // Una opción de recoveryOptions() puede venir sin registro: se crea (o se encuentra) ahora.
        if (! $session->exists) {
            $session = ClassGroup::findOrFail($session->class_group_id)->sessionOn($session->date);
        }
        $student = $absence->student;
        if (! $absence->isOpen()) {
            return [false, 'Esta recuperación ya está usada o ha caducado.'];
        }
        if ($session->date->gt($absence->recover_until)) {
            return [false, 'La clase es posterior al plazo para recuperar ('.fmt_date($absence->recover_until).').'];
        }
        if ($session->cancelled || ! $this->isChangeable($session)) {
            return [false, 'Ya no se puede reservar esta clase.'];
        }
        if ($student->groups()->whereKey($session->class_group_id)->exists()) {
            return [false, 'Esta clase ya es una de tus clases fijas.'];
        }
        if ($session->freeSpots() < 1) {
            return [false, 'Esta clase está completa. Elige otra.'];
        }
        $absence->update(['recovery_session_id' => $session->id]);

        return [true, 'Recuperación reservada: '.$session->label().'.'];
    }

    public function cancelRecovery(Absence $absence): array
    {
        if (! $absence->recoverySession || ! $this->isChangeable($absence->recoverySession)) {
            return [false, 'Ya no se puede anular esta recuperación.'];
        }
        $absence->update(['recovery_session_id' => null]);

        return [true, 'Recuperación anulada. Puedes elegir otra clase.'];
    }

    /* ---------------- Pase de lista ---------------- */

    /** Lista de una clase: fijos, recuperaciones, pruebas y extras, con su asistencia. */
    public function roster(ClassSession $session): array
    {
        $session->loadMissing('group');
        // Un día sin registro todavía (nadie ha pasado lista ni avisado): solo sus alumnos fijos.
        $checks = $session->exists ? $session->attendances()->get()->keyBy('student_id') : collect();
        $absent = $session->exists ? $session->absences()->pluck('student_id')->flip() : collect();
        $rows = [];
        foreach ($session->group->activeStudents()->with('level', 'subscription')->orderBy('first_name')->get() as $s) {
            if ($s->isPausedOn($session->date)) {
                continue; // cuota en pausa: ese día no se le espera
            }
            $rows[$s->id] = ['student' => $s, 'kind' => 'regular', 'notified' => isset($absent[$s->id])];
        }
        foreach ($session->exists ? $session->recoveries()->with('student.level')->get() : [] as $a) {
            $rows[$a->student_id] = ['student' => $a->student, 'kind' => 'recovery', 'notified' => false];
        }
        foreach ($session->exists ? Student::where('trial_session_id', $session->id)->get() : [] as $s) {
            $rows[$s->id] = ['student' => $s, 'kind' => 'trial', 'notified' => false];
        }
        foreach ($checks as $studentId => $att) {
            if (! isset($rows[$studentId])) {
                $rows[$studentId] = ['student' => $att->student, 'kind' => $att->kind, 'notified' => false];
            }
        }
        foreach ($rows as $id => &$row) {
            $row['present'] = isset($checks[$id]);
        }

        return array_values($rows);
    }

    /** Marca o desmarca asistencia. Si el alumno no es de la clase y tiene recuperaciones pendientes, consume una. */
    public function check(ClassSession $session, Student $student, bool $present, User $by): string
    {
        return $this->mark($session, $student, $present, $by)['kind'];
    }

    /**
     * Lo mismo, diciendo además si ha cambiado algo y si se ha devuelto una recuperación.
     * Al quitar la marca de quien vino a recuperar sin reserva, la recuperación vuelve a estar pendiente:
     * una marca por error no le cuesta una clase a la familia. La que estaba reservada sigue reservada.
     *
     * @return array{changed: bool, kind: string, returned: bool, used: bool}
     */
    public function mark(ClassSession $session, Student $student, bool $present, User $by): array
    {
        $existing = Attendance::where('class_session_id', $session->id)->where('student_id', $student->id)->first();
        if (! $present) {
            $returned = false;
            if ($existing?->absence_id) {
                $returned = (bool) Absence::whereKey($existing->absence_id)->where('recovery_session_id', $session->id)->update(['recovery_session_id' => null]);
            }
            $existing?->delete();

            return ['changed' => (bool) $existing, 'kind' => $existing?->kind ?? 'regular', 'returned' => $returned, 'used' => false];
        }
        if ($existing) {
            return ['changed' => false, 'kind' => $existing->kind, 'returned' => false, 'used' => false];
        }
        $kind = $this->kindFor($session, $student);
        $used = null;
        if ($kind === 'extra') {
            // Si viene a recuperar sin reserva previa, se usa su recuperación más antigua.
            $used = $student->absences()->whereNull('recovery_session_id')->whereDate('recover_until', '>=', $session->date)->oldest('id')->first();
            if ($used) {
                $used->update(['recovery_session_id' => $session->id]);
                $kind = 'recovery';
            }
        }
        Attendance::create([
            'class_session_id' => $session->id, 'student_id' => $student->id, 'kind' => $kind,
            'checked_by' => $by->id, 'checked_at' => now(), 'absence_id' => $used?->id,
        ]);

        return ['changed' => true, 'kind' => $kind, 'returned' => false, 'used' => (bool) $used];
    }

    /** Apunta en el historial del alumno una corrección de asistencia (desde el panel, o del monitor en un día pasado). */
    public function logCorrection(ClassSession $session, Student $student, bool $present, array $result): void
    {
        if (! $result['changed']) {
            return;
        }
        $session->loadMissing('group.level');
        Audit::student($student, $present ? 'attendance.add' : 'attendance.remove',
            DAY_NAMES[$session->date->dayOfWeekIso].' '.fmt_date($session->date).' · '.$session->group->label(false)
            .' · '.Attendance::KINDS[$result['kind']].($result['returned'] ? ' · se le devuelve la clase por recuperar' : '').($result['used'] ? ' · gasta una clase por recuperar' : ''));
    }

    public function kindFor(ClassSession $session, Student $student): string
    {
        if ($student->trial_session_id === $session->id) {
            return 'trial';
        }
        if ($student->status === 'active' && $student->groups()->whereKey($session->class_group_id)->exists()) {
            return 'regular';
        }
        if (Absence::where('student_id', $student->id)->where('recovery_session_id', $session->id)->exists()) {
            return 'recovery';
        }

        return 'extra';
    }
}
