<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Student;
use App\Services\Agenda;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Asistencia de un día concreto de una clase: quién vino y corregirlo.
 * La lista se pasa en la app de monitores; aquí se arregla lo que se marcó mal.
 */
class AttendanceController extends Controller
{
    public function __construct(private Agenda $agenda) {}

    /** La lista de ese día. Abrirla no crea el registro del día. */
    public function show(int $group, string $date)
    {
        $group = ClassGroup::with('level', 'monitor')->findOrFail($group);
        $day = Carbon::parse($date);
        abort_unless($day->dayOfWeekIso === (int) $group->weekday, 404);
        $session = ClassSession::findFor($group->id, $day) ?? new ClassSession(['class_group_id' => $group->id, 'date' => $day->toDateString()]);
        $session->setRelation('group', $group);
        $session->exists && $session->loadMissing('substitute');
        $checks = $session->exists ? $session->attendances()->with('checker')->get()->keyBy('student_id') : collect();
        $rows = array_map(fn (array $r) => $r + ['check' => $checks->get($r['student']->id)], $this->agenda->roster($session));
        $came = count(array_filter($rows, fn ($r) => $r['present']));
        $last = $checks->sortByDesc('checked_at')->first();

        return view('admin.groups.day', [
            'title' => 'Asistencia · '.fmt_date($day), 'group' => $group, 'day' => $day, 'session' => $session, 'rows' => $rows,
            'came' => $came, 'notified' => count(array_filter($rows, fn ($r) => $r['notified'] && ! $r['present'])), 'last' => $last,
            'future' => $day->gt(today()),
            // Quién se puede añadir: en alta o de prueba y que no esté ya en la lista de ese día.
            'candidates' => $day->gt(today()) || $session->cancelled ? collect() : Student::whereIn('status', ['active', 'trial'])

                ->whereNotIn('id', array_map(fn ($r) => $r['student']->id, $rows))->with('level', 'groups')
                ->withCount(['absences as credits' => fn ($q) => $q->whereNull('recovery_session_id')->whereDate('recover_until', '>=', $day->toDateString())])->orderBy('first_name')->orderBy('last_name')->get(),
        ]);
    }

    /** Marca o quita la asistencia de un alumno ese día. */
    public function mark(Request $request, int $group, string $date)
    {
        $data = $request->validate(['student' => 'required|integer', 'present' => 'required|boolean'], ['student.required' => 'Elige un alumno.']);

        return $this->apply($request, ClassGroup::with('level')->findOrFail($group), Carbon::parse($date), Student::findOrFail($data['student']), (bool) $data['present']);
    }

    /** Lo mismo desde la ficha del alumno, eligiendo la clase y el día. */
    public function markFor(Request $request, Student $student)
    {
        $data = $request->validate(['group' => 'required|integer|exists:class_groups,id', 'date' => 'required|date_format:Y-m-d'],
            ['group.required' => 'Elige la clase.', 'date.required' => 'Elige el día.']);

        return $this->apply($request, ClassGroup::with('level')->findOrFail($data['group']), Carbon::parse($data['date']), $student, true);
    }

    private function apply(Request $request, ClassGroup $group, Carbon $day, Student $student, bool $present)
    {
        $when = mb_strtolower(DAY_NAMES[$day->dayOfWeekIso]).' '.fmt_date($day);
        if ($day->dayOfWeekIso !== (int) $group->weekday) {
            return back()->withInput()->with('error', 'Esa clase es los '.mb_strtolower(DAY_NAMES[$group->weekday]).': el '.fmt_date($day).' no hay.');
        }
        if ($present && $day->gt(today())) {
            return back()->withInput()->with('error', 'El '.$when.' aún no ha llegado: la asistencia se marca cuando se da la clase.');
        }
        $session = ClassSession::findFor($group->id, $day);
        if ($present && $session?->cancelled) {
            return back()->withInput()->with('error', 'El '.$when.' no hubo esa clase ('.mb_strtolower($session->offLabel()).'): no se puede marcar asistencia.');
        }
        if (! $present && ! $session) {
            return back()->with('ok', $student->fullName().' no tenía la asistencia marcada el '.$when.'. No ha cambiado nada.');
        }
        $session ??= $group->sessionOn($day);
        $session->setRelation('group', $group);
        $result = $this->agenda->mark($session, $student, $present, $request->user());
        $this->agenda->logCorrection($session, $student, $present, $result);
        if (! $result['changed']) {
            return back()->with('ok', $student->fullName().($present ? ' ya tenía la asistencia marcada el ' : ' no tenía la asistencia marcada el ').$when.'. No ha cambiado nada.');
        }
        $kind = $result['kind'];

        return back()->with('ok', $present
            ? $student->fullName().' consta como que vino el '.$when.' ('.Attendance::KINDS[$kind].').'
                .($result['used'] ? ' Se le ha descontado una clase por recuperar.' : '').' No se avisa a la familia.'
            : 'Asistencia quitada: '.$student->fullName().' consta como que no vino el '.$when.'.'
                .($result['returned'] ? ' Se le devuelve la clase por recuperar.' : '').' No se avisa a la familia.');
    }
}
