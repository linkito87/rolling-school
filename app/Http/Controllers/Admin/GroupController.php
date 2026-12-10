<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Billing;
use App\Services\Broadcaster;
use App\Services\Calendar;
use App\Services\Enrollment;
use App\Support\Audit;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class GroupController extends Controller
{
    /**
     * Clases de la semana: por modalidad y nivel, con los días en que se dan. Cada día es una clase con su
     * lista de alumnos; aquí se ven juntas las que comparten modalidad, nivel y hora.
     */
    public function index(Request $request)
    {
        // El calendario (semana y mes) vivía aquí: los enlaces antiguos siguen funcionando.
        if (in_array($request->query('vista'), ['semana', 'mes'], true)) {
            return redirect('/admin/calendario?'.http_build_query($request->only('vista', 'fecha', 'modalidad')));
        }
        $groups = ClassGroup::with('level', 'monitor')->withCount('activeStudents', 'students', 'waitlist')
            ->orderBy('starts_at')->orderBy('weekday')->get();
        if ($request->query('export') === 'xlsx') {
            return Xlsx::download('clases', ['modality' => 'Modalidad', 'level' => 'Nivel', 'day' => 'Día', 'time' => 'Horario',
                'monitor' => 'Monitor', 'location' => 'Lugar', 'students' => 'Alumnos activos', 'capacity' => 'Aforo', 'active' => 'Activa'],
                $groups->sortBy(fn (ClassGroup $g) => [$g->modality, $g->level?->position ?? 999, $g->weekday, $g->starts_at])->map(fn (ClassGroup $g) => [
                    'modality' => modality_label($g->modality), 'level' => $g->level?->name ?? 'Todos', 'day' => DAY_NAMES[$g->weekday], 'time' => $g->time(),
                    'monitor' => $g->monitor?->displayName(), 'location' => $g->location, 'students' => $g->active_students_count,
                    'capacity' => $g->capacity, 'active' => (bool) $g->active,
                ]));
        }

        $levels = Level::ordered();
        $modalities = [];
        foreach (config('school.modalities') as $key => $label) {
            $rows = $groups->where('modality', $key)
                ->groupBy(fn (ClassGroup $g) => ($g->level_id ?? 0).'|'.substr($g->starts_at, 0, 5).'|'.substr($g->ends_at, 0, 5))
                ->map(fn ($set) => [
                    'ids' => $set->pluck('id')->all(), 'first' => $set->first(), 'level' => $set->first()->level,
                    'time' => $set->first()->time(), 'days' => $set->groupBy('weekday'),
                    'booked' => $set->sum('active_students_count'), 'capacity' => $set->sum('capacity'), 'waiting' => $set->sum('waitlist_count'),
                    'fixed' => (int) $set->sum('students_count'), 'daylist' => $this->dayList($set->pluck('weekday')->map(fn ($d) => (int) $d)->unique()->all()),
                    'monitors' => $set->map(fn (ClassGroup $g) => $g->monitor?->displayName())->filter()->unique()->values(),
                    'locations' => $set->pluck('location')->filter()->unique()->values(),
                    'order' => sprintf('%05d %s', $set->first()->level?->position ?? 99999, substr($set->first()->starts_at, 0, 5)),
                ])->sortBy('order')->values();
            $modalities[$key] = ['label' => $label, 'rows' => $rows, 'classes' => $groups->where('modality', $key)->count(),
                'students' => $groups->where('modality', $key)->sum('active_students_count')];
        }

        return view('admin.groups.index', [
            'title' => 'Clases', 'modalities' => $modalities, 'total' => $groups->count(),
            'levels' => $levels, 'monitors' => User::whereIn('role', ['monitor', 'admin'])->orderBy('name')->get(),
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

        // Los últimos días que ya pasaron, con cuántos vinieron: desde ahí se corrige la asistencia.
        $past = [];
        if ($group->exists) {
            $from = max(today()->subWeeks(8), $group->created_at?->copy()->startOfDay() ?? today()->subWeeks(8));
            foreach (array_reverse($group->datesBetween($from, today()->subDay())) as $d) {
                $session = ClassSession::findFor($group->id, $d);
                $past[] = ['date' => $d, 'session' => $session, 'came' => $session ? $session->attendances()->count() : 0];
            }
        }

        return view('admin.groups.form', [
            'title' => $group->exists ? $group->label() : 'Nueva clase', 'past' => $past, 'group' => $group, 'levels' => Level::ordered(),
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

    /** El alta es un diálogo del listado: este enlace lo abre. */
    public function create()
    {
        return redirect('/admin/clases?nueva=1');
    }

    public function edit(ClassGroup $group)
    {
        return $this->form($group);
    }

    private function validated(Request $request, bool $severalDays = false): array
    {
        return $request->validate([
            'modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'level_id' => 'nullable|exists:levels,id',
            'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|after:starts_at',
            'capacity' => 'required|integer|min:1|max:200', 'monitor_id' => 'nullable|exists:users,id', 'location' => 'nullable|string|max:80',
        ] + ($severalDays
            ? ['days' => 'required|array|min:1', 'days.*' => 'integer|between:1,7']
            : ['weekday' => 'required|integer|between:1,7']),
            ['days.required' => 'Marca al menos un día de la semana.', 'ends_at.after' => 'La clase tiene que terminar después de empezar.']);
    }

    /** Días en texto: «lunes», «lunes y miércoles», «lunes, miércoles y viernes». */
    private function dayList(array $days): string
    {
        sort($days);

        return collect($days)->map(fn ($d) => mb_strtolower(DAY_NAMES[$d]))->join(', ', ' y ');
    }

    /** Alta. Desde el listado se marcan varios días: cada día es una clase con su propia lista de alumnos. */
    public function store(Request $request)
    {
        if (! $request->has('days')) {
            $group = ClassGroup::create($this->validated($request) + ['active' => true]);
            if ($request->filled('back')) {
                return redirect(safe_next($request->input('back'), '/admin/clases'))->with('ok', 'Clase creada: '.$group->label().'.');
            }

            return redirect('/admin/clases/'.$group->id)->with('ok', 'Clase creada.');
        }

        $data = $this->validated($request, true);
        $days = array_values(array_unique(array_map('intval', $data['days'])));
        unset($data['days']);
        $made = [];
        $already = [];
        foreach ($days as $day) {
            $same = ClassGroup::where('modality', $data['modality'])->where('weekday', $day)->get()
                ->first(fn (ClassGroup $g) => substr($g->starts_at, 0, 5) === $data['starts_at'] && (int) $g->level_id === (int) ($data['level_id'] ?? 0));
            if ($same) {
                $already[] = $day;

                continue;
            }
            $group = ClassGroup::create($data + ['weekday' => $day, 'active' => true]);
            Audit::log('group.create', $group->label());
            $made[] = $day;
        }
        if (! $made) {
            return back()->withInput()->with('error', 'Esa clase ya existe los '.$this->dayList($already).' a esa hora.');
        }
        $what = modality_label($data['modality']).' · '.(Level::find($data['level_id'] ?? 0)?->name ?? 'Todos los niveles');

        return redirect('/admin/clases')->with('ok', 'Clase creada: '.$what.', '.$this->dayList($made).' de '.$data['starts_at'].' a '.$data['ends_at'].'.'
            .($already ? ' Los '.$this->dayList($already).' ya existía.' : '').' Ahora puedes abrir cada día para añadir alumnos.');
    }

    /**
     * Días, hora y nivel de una clase del listado (las que comparten modalidad, nivel y hora).
     * Marcar un día nuevo crea esa clase; desmarcar uno la manda a la Papelera, si no tiene alumnos.
     */
    public function slot(Request $request, Broadcaster $broadcaster)
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'days' => 'required|array|min:1', 'days.*' => 'integer|between:1,7',
            'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|after:starts_at',
            'level_id' => 'nullable|exists:levels,id',
        ], ['days.required' => 'Marca al menos un día de la semana.', 'ends_at.after' => 'La clase tiene que terminar después de empezar.']);
        $groups = ClassGroup::with('level')->withCount('students')->whereKey($data['ids'])->orderBy('weekday')->get();
        abort_if($groups->isEmpty() || $groups->pluck('modality')->unique()->count() > 1, 404);
        $days = array_values(array_unique(array_map('intval', $data['days'])));

        $busy = $groups->filter(fn (ClassGroup $g) => ! in_array((int) $g->weekday, $days, true) && $g->students_count);
        if ($busy->isNotEmpty()) {
            return back()->with('error', 'No se puede quitar '.$busy->map(fn ($g) => 'el '.mb_strtolower(DAY_NAMES[$g->weekday]))->join(', ', ' ni ')
                .': tiene alumnos. Abre ese día y cambia antes a sus alumnos de clase.');
        }

        $first = $groups->first();
        $removed = [];
        $changed = false;
        $moved = collect(); // clases a las que les cambia la hora
        $was = substr($first->starts_at, 0, 5).' a '.substr($first->ends_at, 0, 5);
        foreach ($groups as $g) {
            if (! in_array((int) $g->weekday, $days, true)) {
                $removed[] = (int) $g->weekday;
                Audit::log('group.remove', $g->label());
                $g->delete();

                continue;
            }
            $timeChanged = substr($g->starts_at, 0, 5) !== $data['starts_at'] || substr($g->ends_at, 0, 5) !== $data['ends_at'];
            $g->fill(['starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'level_id' => $data['level_id'] ?? null]);
            if ($timeChanged || (int) $g->getOriginal('level_id') !== (int) $g->level_id) {
                $g->save();
                $changed = true;
                if ($timeChanged) {
                    $moved->push($g);
                    Audit::log('group.time', $g->load('level')->label(), 'Antes, de '.$was);
                }
            }
        }
        $added = [];
        foreach (array_diff($days, $groups->pluck('weekday')->map(fn ($d) => (int) $d)->all()) as $day) {
            $new = ClassGroup::create([
                'modality' => $first->modality, 'level_id' => $data['level_id'] ?? null, 'weekday' => $day,
                'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'capacity' => $first->capacity,
                'monitor_id' => $first->monitor_id, 'location' => $first->location, 'active' => true,
            ]);
            Audit::log('group.create', $new->load('level')->label());
            $added[] = $day;
        }

        $parts = array_filter([
            $added ? 'Añadido: '.$this->dayList($added).'.' : null,
            $removed ? 'Quitado: '.$this->dayList($removed).' (está en la Papelera).' : null,
            $changed ? 'Hora y nivel guardados.' : null,
        ]);

        $done = $parts ? implode(' ', $parts) : 'No había nada que cambiar.';
        if ($request->boolean('notify')) {
            if ($moved->isEmpty()) {
                return redirect('/admin/clases')->with('ok', $done.' No ha cambiado la hora, así que no hay nada que avisar. No se ha enviado ningún email.');
            }
            $days = $this->dayList($moved->pluck('weekday')->map(fn ($d) => (int) $d)->all());
            $name = modality_label($first->modality).' · '.(Level::find($data['level_id'] ?? 0)?->name ?? 'Todos los niveles');
            $draft = $this->scheduleDraft($broadcaster, $moved, $name, 'Antes: '.$days.', de '.$was.'.', 'Ahora: '.$days.', de '.$data['starts_at'].' a '.$data['ends_at'].'.', $request->user());

            return $draft
                ? redirect('/admin/avisos/'.$draft->id)->with('ok', $done.' Hemos preparado el aviso para '.$draft->total.' '.($draft->total === 1 ? 'cuenta' : 'cuentas').': revísalo y envíalo. Todavía no se ha enviado nada.')
                : redirect('/admin/clases')->with('ok', $done.' Esos días no tienen alumnos activos: no hay a quién avisar. No se ha enviado ningún email.');
        }

        return redirect('/admin/clases')->with('ok', $done.' No se ha enviado ningún email.');
    }

    /**
     * Borrador de aviso de cambio de horario para las cuentas con alumnos activos en esas clases.
     * No envía nada: lo revisa y lo envía una persona desde Avisos. Devuelve null si no hay a quién avisar.
     */
    private function scheduleDraft(Broadcaster $broadcaster, Collection $groups, string $name, string $before, string $after, ?User $by): ?Broadcast
    {
        $accounts = Student::where('status', 'active')->whereHas('groups', fn ($q) => $q->whereIn('class_groups.id', $groups->pluck('id')))->pluck('guardian_id')->unique();
        $users = User::whereIn('id', $accounts)->orderBy('name')->get();
        if ($users->isEmpty()) {
            return null;
        }
        $body = implode("\n", [
            'Hola: cambia el horario de la clase de '.$name.'.',
            $before,
            $after,
            'El cambio vale desde la próxima clase y en tu app ya se ve el horario nuevo.',
            'Si no te encaja, responde a este email y buscamos otra clase.',
        ]);

        return $broadcaster->draft('notice', 'Cambio de horario: '.$name, $body, $users, 'Clase: '.$name, $by);
    }

    public function update(Request $request, ClassGroup $group, Broadcaster $broadcaster)
    {
        $when = fn (ClassGroup $g) => mb_strtolower(DAY_NAMES[$g->weekday]).', de '.substr($g->starts_at, 0, 5).' a '.substr($g->ends_at, 0, 5).($g->location ? ' · '.$g->location : '');
        $before = $when($group);
        $group->update($this->validated($request));
        $after = $when($group);
        if ($before !== $after) {
            Audit::log('group.time', $group->load('level')->label(), 'Antes: '.$before);
        }
        $back = redirect('/admin/clases/'.$group->id.'?tab=datos');
        if (! $request->boolean('notify')) {
            return $back->with('ok', 'Clase guardada. No se ha enviado ningún email.');
        }
        if ($before === $after) {
            return $back->with('ok', 'Clase guardada. No han cambiado el día, la hora ni el lugar, así que no hay nada que avisar. No se ha enviado ningún email.');
        }
        $name = modality_label($group->modality).' · '.($group->level?->name ?? 'Todos los niveles');
        $draft = $this->scheduleDraft($broadcaster, collect([$group]), $name, 'Antes: '.$before.'.', 'Ahora: '.$after.'.', $request->user());

        return $draft
            ? redirect('/admin/avisos/'.$draft->id)->with('ok', 'Clase guardada. Hemos preparado el aviso para '.$draft->total.' '.($draft->total === 1 ? 'cuenta' : 'cuentas').': revísalo y envíalo. Todavía no se ha enviado nada.')
            : $back->with('ok', 'Clase guardada. No tiene alumnos activos: no hay a quién avisar. No se ha enviado ningún email.');
    }

    public function destroy(Request $request, ClassGroup $group, Calendar $calendar)
    {
        if ($group->students()->exists()) {
            return back()->with('error', 'Esta clase tiene alumnos: pásalos antes a otra clase (o desactívala si es solo por un tiempo).');
        }
        $released = $calendar->removeGroup($group, $request->user());

        return redirect('/admin/clases')->with('ok', 'Clase eliminada: '.$group->label().'. Está en la Papelera. '.$this->releasedNote($released));
    }

    /** Elimina desde el listado una clase entera: todos los días que comparten modalidad, nivel y hora. */
    public function destroyRow(Request $request, Calendar $calendar)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => 'integer']);
        $groups = ClassGroup::with('level')->withCount('students')->whereKey($data['ids'])->orderBy('weekday')->get();
        abort_if($groups->isEmpty(), 404);
        $busy = $groups->filter(fn (ClassGroup $g) => $g->students_count);
        if ($busy->isNotEmpty()) {
            return back()->with('error', 'No se puede eliminar: '.$busy->map(fn ($g) => 'el '.mb_strtolower(DAY_NAMES[$g->weekday]))->join(', ', ' y ')
                .' '.($busy->count() === 1 ? 'tiene' : 'tienen').' alumnos. Abre '.($busy->count() === 1 ? 'ese día' : 'esos días').' y pásalos antes a otra clase.');
        }
        $first = $groups->first();
        $released = 0;
        foreach ($groups as $g) {
            $released += $calendar->removeGroup($g, $request->user());
        }
        $what = modality_label($first->modality).' · '.($first->level?->name ?? 'Todos los niveles').', '
            .$this->dayList($groups->pluck('weekday')->map(fn ($d) => (int) $d)->all()).' de '.substr($first->starts_at, 0, 5).' a '.substr($first->ends_at, 0, 5);

        return redirect('/admin/clases')->with('ok', 'Clase eliminada: '.$what.'. Está en la Papelera, donde puedes recuperarla o eliminarla para siempre. '.$this->releasedNote($released));
    }

    private function releasedNote(int $released): string
    {
        return $released
            ? 'Se '.($released === 1 ? 'ha liberado 1 reserva (recuperación o prueba) y se ha avisado por email a esa familia.' : 'han liberado '.$released.' reservas (recuperaciones o pruebas) y se ha avisado por email a esas familias.')
            : 'No se ha enviado ningún email.';
    }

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
