<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Billing;
use App\Services\Calendar;
use App\Services\Enrollment;
use App\Services\Schedule;
use App\Support\Audit;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class GroupController extends Controller
{
    public function index(Request $request)
    {
        $groups = ClassGroup::with('level', 'monitor')->withCount('activeStudents', 'waitlist')
            ->when($request->query('modalidad'), fn ($q, $v) => $q->where('modality', $v))
            ->orderBy('weekday')->orderBy('starts_at')->get();
        if ($request->query('export') === 'xlsx') {
            return Xlsx::download('clases', ['day' => 'Día', 'time' => 'Horario', 'modality' => 'Modalidad', 'level' => 'Nivel',
                'monitor' => 'Monitor', 'location' => 'Lugar', 'students' => 'Alumnos activos', 'capacity' => 'Aforo', 'active' => 'Activa'],
                $groups->map(fn (ClassGroup $g) => [
                    'day' => DAY_NAMES[$g->weekday], 'time' => $g->time(), 'modality' => modality_label($g->modality), 'level' => $g->level?->name ?? 'Todos',
                    'monitor' => $g->monitor?->displayName(), 'location' => $g->location, 'students' => $g->active_students_count,
                    'capacity' => $g->capacity, 'active' => (bool) $g->active,
                ]));
        }

        $view = in_array($request->query('vista'), ['semana', 'mes', 'lista'], true) ? $request->query('vista') : 'semana';
        $date = rescue(fn () => Carbon::parse((string) $request->query('fecha', today()->toDateString())), today(), false)->startOfDay();
        $schedule = app(Schedule::class);
        $modality = $request->query('modalidad') ?: null;

        return view('admin.groups.index', [
            'title' => 'Clases', 'view' => $view, 'date' => $date, 'groups' => $groups, 'byDay' => $groups->groupBy('weekday'),
            'week' => $view === 'semana' ? $schedule->week($date, $modality) : null,
            'month' => $view === 'mes' ? $schedule->month($date, $modality) : null,
            'upcomingHolidays' => Holiday::where('ends_on', '>=', today()->toDateString())->orderBy('starts_on')->get(),
            'cancelled' => ClassSession::where('cancelled', true)->whereNull('holiday_id')->where('date', '>=', today()->toDateString())
                ->with('group.level')->orderBy('date')->limit(20)->get(),
            'inactive' => ClassGroup::where('active', false)->with('level')->withCount('activeStudents')->orderBy('weekday')->get(),
            'levels' => Level::ordered(), 'monitors' => User::whereIn('role', ['monitor', 'admin'])->orderBy('name')->get(),
        ]);
    }

    private function form(ClassGroup $group)
    {
        $upcoming = [];
        if ($group->exists) {
            foreach (array_slice($group->datesBetween(today(), today()->addWeeks(8)), 0, 8) as $d) {
                $upcoming[] = ['date' => $d, 'session' => ClassSession::findFor($group->id, $d)?->load('substitute')];
            }
        }

        return view('admin.groups.form', [
            'title' => $group->exists ? $group->label() : 'Nueva clase', 'group' => $group, 'levels' => Level::ordered(),
            'monitors' => User::whereIn('role', ['monitor', 'admin'])->orderBy('name')->get(),
            'students' => $group->exists ? $group->students()->with('level', 'guardian', 'subscription')->orderBy('first_name')->get() : collect(),
            // Quién se puede añadir: de la misma modalidad, no de baja y que aún no esté en esta clase.
            'candidates' => $group->exists ? Student::where('modality', $group->modality)->where('status', '!=', 'cancelled')
                ->whereDoesntHave('groups', fn ($q) => $q->whereKey($group->id))->with('level', 'groups', 'subscription')
                ->orderBy('first_name')->orderBy('last_name')->get() : collect(),
            'upcoming' => $upcoming,
            'waitlist' => $group->exists ? $group->waitlist()->with('student.guardian', 'student.groups', 'student.subscription')->get() : collect(),
        ]);
    }

    public function create()
    {
        return $this->form(new ClassGroup(['capacity' => 15, 'active' => true, 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'modality' => 'clasico']));
    }

    public function edit(ClassGroup $group)
    {
        return $this->form($group);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'level_id' => 'nullable|exists:levels,id', 'weekday' => 'required|integer|between:1,7',
            'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|after:starts_at',
            'capacity' => 'required|integer|min:1|max:200', 'monitor_id' => 'nullable|exists:users,id', 'location' => 'nullable|string|max:80',
        ]);

        return $data;
    }

    public function store(Request $request)
    {
        $group = ClassGroup::create($this->validated($request) + ['active' => true]);
        if ($request->filled('back')) {
            return redirect(safe_next($request->input('back'), '/admin/clases'))->with('ok', 'Clase creada: '.$group->label().'.');
        }

        return redirect('/admin/clases/'.$group->id)->with('ok', 'Clase creada.');
    }

    public function update(Request $request, ClassGroup $group)
    {
        $group->update($this->validated($request));

        return redirect('/admin/clases/'.$group->id.'?tab=datos')->with('ok', 'Clase guardada.');
    }

    public function destroy(ClassGroup $group)
    {
        if ($group->students()->exists()) {
            return back()->with('error', 'Esta clase tiene alumnos: cámbialos de grupo o desactívala.');
        }
        $group->delete();
        Audit::log('group.remove', $group->label());

        return redirect('/admin/clases')->with('ok', 'Clase eliminada.');
    }

    /** Cancela una fecha concreta con un motivo: se avisa a los apuntados. */
    public function cancelSession(Request $request, ClassGroup $group, string $date, Calendar $calendar)
    {
        $data = $request->validate(['reason' => 'required|string|min:4|max:250']);
        $session = $group->sessionOn($date);
        if ($session->date->lt(today())) {
            return back()->with('error', 'No se puede cancelar una clase pasada.');
        }
        [$ok, $msg] = $calendar->cancelSession($session, $data['reason'], $request->user());

        return back()->with($ok ? 'ok' : 'error', $msg);
    }

    public function restoreSession(Request $request, ClassGroup $group, string $date, Calendar $calendar)
    {
        [$ok, $msg] = $calendar->restoreSession($group->sessionOn($date), $request->user());

        return back()->with($ok ? 'ok' : 'error', $msg);
    }

    /** Desactiva la clase semanal con un motivo (se avisa a sus alumnos) o la vuelve a activar. */
    public function availability(Request $request, ClassGroup $group, Calendar $calendar)
    {
        if ($group->active) {
            $data = $request->validate(['reason' => 'required|string|min:4|max:250']);
            $n = $calendar->disableGroup($group, $data['reason'], $request->user());

            return back()->with('ok', 'Clase desactivada.'.($n ? ' Se ha avisado a '.$n.' '.($n === 1 ? 'alumno' : 'alumnos').'.' : ''));
        }
        $calendar->enableGroup($group, $request->user());

        return back()->with('ok', 'Clase activada de nuevo.');
    }

    /** Añade alumnos a la clase desde la propia clase. */
    public function addStudents(Request $request, ClassGroup $group, Enrollment $enrollment)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer'], ['ids.required' => 'Marca al menos un alumno.']);
        $done = [];
        $skipped = [];
        foreach (Student::with('subscription')->whereKey($data['ids'])->get() as $s) {
            [$ok, $why] = $enrollment->add($s, $group);
            $ok ? $done[] = $s : $skipped[] = $s->fullName().' ('.$why.')';
        }
        $sent = $request->boolean('notify') && $done;
        if ($sent) {
            foreach ($done as $s) {
                $enrollment->notify($s);
            }
        }
        $n = count($done);
        $msg = $n.' '.($n === 1 ? 'alumno añadido' : 'alumnos añadidos').'.'
            .($skipped ? ' Sin cambios: '.implode(', ', $skipped).'.' : '')
            .($sent ? ' Les hemos avisado por email.' : ' No se ha enviado ningún email.');

        return redirect('/admin/clases/'.$group->id.'?tab=alumnos')->with($n ? 'ok' : 'error', $msg);
    }

    public function removeStudent(ClassGroup $group, Student $student, Enrollment $enrollment)
    {
        $enrollment->remove($student, $group);
        $waiting = $group->waitlist()->count();

        return redirect('/admin/clases/'.$group->id.'?tab='.($waiting ? 'espera' : 'alumnos'))->with('ok', $student->fullName().' ya no está en esta clase. No se ha enviado ningún email.'
            .($waiting ? ' Queda una plaza libre y hay '.$waiting.' '.($waiting === 1 ? 'persona' : 'personas').' en lista de espera.' : ''));
    }

    /* ---------------- Lista de espera ---------------- */

    public function waitAdd(Request $request, ClassGroup $group)
    {
        $data = $request->validate([
            'student_id' => 'nullable|integer|exists:students,id', 'name' => 'nullable|required_without:student_id|string|max:120',
            'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:190', 'note' => 'nullable|string|max:190',
        ], ['name.required_without' => 'Elige un alumno o escribe el nombre de la persona.']);
        $student = ! empty($data['student_id']) ? Student::find($data['student_id']) : null;
        if ($student && $group->waitlist()->where('student_id', $student->id)->exists()) {
            return back()->with('error', $student->fullName().' ya está en la lista de espera de esta clase.');
        }
        if ($student && $student->groups()->whereKey($group->id)->exists()) {
            return back()->with('error', $student->fullName().' ya está en esta clase.');
        }
        $entry = $group->waitlist()->create([
            'student_id' => $student?->id, 'name' => $student ? $student->fullName() : trim($data['name']),
            'phone' => $data['phone'] ?? null, 'email' => isset($data['email']) ? mb_strtolower($data['email']) : null,
            'note' => $data['note'] ?? null, 'created_by' => $request->user()->id,
        ]);
        $student ? Audit::student($student, 'waitlist.add', $group->label()) : Audit::log('waitlist.add', $entry->name.' · '.$group->label());

        return redirect('/admin/clases/'.$group->id.'?tab=espera')->with('ok', $entry->name.' está en la lista de espera. No se ha enviado ningún email.');
    }

    private function entry(ClassGroup $group, int $entry): WaitlistEntry
    {
        return $group->waitlist()->with('student.guardian')->findOrFail($entry);
    }

    /** Email a quien espera: hay una plaza libre. No le da la plaza. */
    public function waitNotify(ClassGroup $group, int $entry, Billing $billing)
    {
        $e = $this->entry($group, $entry);
        $email = $e->contactEmail();
        if (! $email) {
            return back()->with('error', 'No tenemos el email de '.$e->displayName().'. Llámale'.($e->contactPhone() ? ' al '.$e->contactPhone() : '').'.');
        }
        $user = $e->student?->guardian ?? new User(['email' => $email, 'name' => $e->name]);
        $billing->notify($user, 'Hay una plaza libre para '.($e->student?->first_name ?? $e->name), [
            'Se ha quedado una plaza libre en la clase que estabais esperando:',
            '• '.$group->label().($group->location ? ' · '.$group->location : ''),
            'Si la queréis, respondednos a este email o escribidnos cuanto antes y os la guardamos. Las plazas se dan por orden de respuesta.',
        ]);
        $e->update(['notified_at' => now()]);
        $e->student ? Audit::student($e->student, 'waitlist.notify', $group->label()) : Audit::log('waitlist.notify', $e->name.' · '.$group->label());

        return redirect('/admin/clases/'.$group->id.'?tab=espera')->with('ok', 'Hemos avisado a '.$email.' de que hay plaza. Sigue en la lista hasta que le des la plaza o le quites.');
    }

    /** Pasa al alumno de la lista de espera a la clase. */
    public function waitPlace(Request $request, ClassGroup $group, int $entry, Enrollment $enrollment)
    {
        $e = $this->entry($group, $entry);
        abort_unless($e->student, 404);
        [$ok, $why] = $enrollment->add($e->student, $group);
        if (! $ok) {
            return back()->with('error', 'No se ha podido: '.$e->student->fullName().' '.$why.'.');
        }
        $e->delete();
        Audit::student($e->student, 'waitlist.place', $group->label());
        $sent = $request->boolean('notify');
        if ($sent) {
            $enrollment->notify($e->student);
        }

        return redirect('/admin/clases/'.$group->id.'?tab=alumnos')->with('ok', $e->student->fullName().' ya tiene plaza en esta clase.'
            .($sent ? ' Le hemos avisado a '.$e->student->guardian->email.'.' : ' No se ha enviado ningún email.'));
    }

    public function waitRemove(ClassGroup $group, int $entry)
    {
        $e = $this->entry($group, $entry);
        $e->delete();
        $e->student ? Audit::student($e->student, 'waitlist.remove', $group->label()) : Audit::log('waitlist.remove', $e->name.' · '.$group->label());

        return redirect('/admin/clases/'.$group->id.'?tab=espera')->with('ok', $e->displayName().' ya no está en la lista de espera. No se ha enviado ningún email.');
    }

    /* ---------------- Sustituciones ---------------- */

    /** Quién da la clase un día concreto. Vacío: su monitor habitual. */
    public function substitute(Request $request, ClassGroup $group, string $date, Billing $billing)
    {
        $data = $request->validate(['substitute_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('role', ['monitor', 'admin'])]]);
        $day = Carbon::parse($date);
        abort_unless($day->dayOfWeekIso === (int) $group->weekday, 404);
        $sub = ! empty($data['substitute_id']) && (int) $data['substitute_id'] !== (int) $group->monitor_id ? User::find($data['substitute_id']) : null;
        $session = $group->sessionOn($day);
        $session->update(['substitute_id' => $sub?->id]);
        $when = mb_strtolower(DAY_NAMES[$day->dayOfWeekIso]).' '.fmt_date($day);
        Audit::log('session.substitute', $group->label(false).' · '.$when.' · '.($sub ? $sub->displayName() : 'vuelve '.($group->monitor?->displayName() ?? 'sin monitor')));
        $sent = $sub && $request->boolean('notify');
        if ($sent) {
            $billing->notify($sub, 'Sustitución: '.$group->label(false).' el '.$when, [
                'Hola'.($sub->name ? ' '.$sub->name : '').', te hemos puesto de sustituto en esta clase:',
                '• '.$group->label(false).' · '.$when.($group->location ? ' · '.$group->location : ''),
                'Ese día te sale en tu app de monitores para pasar lista.',
            ], url('/monitor/clase/'.$group->id.'/'.$day->toDateString()), 'Ver la lista');
        }

        return redirect('/admin/clases/'.$group->id.'?tab=fechas')->with('ok', $sub
            ? 'El '.$when.' da la clase '.$sub->displayName().'.'.($sent ? ' Le hemos avisado a '.$sub->email.'.' : ' No se ha enviado ningún email.')
            : 'El '.$when.' da la clase su monitor habitual. No se ha enviado ningún email.');
    }
}
