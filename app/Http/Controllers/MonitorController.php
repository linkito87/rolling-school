<?php

namespace App\Http\Controllers;

use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Student;
use App\Services\Agenda;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/** App del monitor: sus clases del día y pase de lista. */
class MonitorController extends Controller
{
    public function __construct(private Agenda $agenda) {}

    /** ¿Se ven todas las clases o solo las propias? El equipo ve todas salvo que pida las suyas; el monitor, al revés. */
    private function showsAll(): bool
    {
        return Auth::user()->isAdmin() ? ! request()->query('mias') : (bool) request()->query('todas');
    }

    /** Clases del día: las suyas, menos las que ese día da otro, más las que sustituye. */
    private function groupsFor(Carbon $date)
    {
        $user = Auth::user();
        $subs = ClassSession::with('substitute')->where('date', $date->toDateString())->whereNotNull('substitute_id')->get()->keyBy('class_group_id');

        $groups = ClassGroup::where('active', true)->with('level', 'monitor')->where('weekday', $date->dayOfWeekIso)->orderBy('starts_at')->get()
            ->each(fn (ClassGroup $g) => $g->setRelation('substitute', $subs->get($g->id)?->substitute));

        return $this->showsAll() ? $groups : $groups->filter(fn (ClassGroup $g) => $g->substitute ? $g->substitute->id === $user->id : $g->monitor_id === $user->id)->values();
    }

    /** La semana de esa fecha, de lunes a domingo, con cuántas clases toca dar cada día. */
    private function week(Carbon $date): array
    {
        $user = Auth::user();
        $monday = $date->copy()->startOfWeek(Carbon::MONDAY);
        $groups = ClassGroup::where('active', true)->get(['id', 'weekday', 'monitor_id']);
        $subs = ClassSession::whereBetween('date', [$monday->toDateString(), $monday->copy()->addDays(6)->toDateString()])->whereNotNull('substitute_id')
            ->get(['class_group_id', 'date', 'substitute_id'])->keyBy(fn (ClassSession $s) => $s->class_group_id.'|'.$s->date->toDateString());
        $all = $this->showsAll();
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $monday->copy()->addDays($i);
            $days[] = ['date' => $day, 'count' => $groups->where('weekday', $day->dayOfWeekIso)->filter(function (ClassGroup $g) use ($all, $subs, $day, $user) {
                $sub = $subs->get($g->id.'|'.$day->toDateString());

                return $all || ($sub ? $sub->substitute_id === $user->id : $g->monitor_id === $user->id);
            })->count()];
        }

        return $days;
    }

    public function index(Request $request)
    {
        $date = $this->date($request->query('fecha'));
        $clock = now()->format('H:i');
        $rows = $this->groupsFor($date)->map(function (ClassGroup $g) use ($date, $clock) {
            $session = ClassSession::findFor($g->id, $date);
            $expected = $session ? count(array_filter($this->agenda->roster($session), fn ($r) => ! $r['notified'])) : $g->activeStudents()->count();
            $checked = $session ? $session->attendances()->count() : 0;
            $over = $date->lt(today()) || ($date->isToday() && $clock >= substr($g->ends_at, 0, 5));

            return ['group' => $g, 'session' => $session, 'substitute' => $g->substitute, 'expected' => $expected, 'checked' => $checked, 'over' => $over,
                // off: no se da · counting: lista empezada · missing: ya pasó y nadie pasó lista · todo: aún no toca
                'state' => $session?->cancelled ? 'off' : ($checked ? 'counting' : ($over && $expected ? 'missing' : 'todo'))];
        });
        // La siguiente clase de hoy que aún no ha terminado: la pieza protagonista.
        $next = $date->isToday() ? $rows->first(fn ($r) => $r['state'] !== 'off' && ! $r['over']) : null;

        return view('monitor.index', ['title' => 'Mis clases', 'date' => $date, 'rows' => $rows, 'next' => $next, 'week' => $this->week($date), 'all' => $this->showsAll()]);
    }

    /** Pase de lista de un día. Abrirlo no crea el registro del día: nace con la primera marca. */
    public function session(int $group, string $date)
    {
        $group = ClassGroup::with('level', 'monitor')->findOrFail($group);
        $this->authorizeGroup($group);
        $date = Carbon::parse($date);
        abort_unless($date->dayOfWeekIso === (int) $group->weekday, 404);
        $session = ClassSession::findFor($group->id, $date) ?? new ClassSession(['class_group_id' => $group->id, 'date' => $date->toDateString()]);
        $session->setRelation('group', $group);
        $session->exists && $session->loadMissing('substitute');

        return view('monitor.session', ['title' => $group->label(false), 'group' => $group, 'session' => $session, 'roster' => $this->agenda->roster($session),
            'bare' => true, 'bodyClass' => 'has-dock']);
    }

    /** Marca o desmarca a un alumno. Se identifica la clase por horario y fecha; el registro del día se crea aquí si hace falta. */
    public function check(Request $request)
    {
        $data = $request->validate(['session' => 'nullable|integer', 'group' => 'required_without:session|integer', 'date' => 'required_with:group|date_format:Y-m-d',
            'student' => 'required|integer', 'present' => 'required|boolean']);
        $present = (bool) $data['present'];
        if (! empty($data['session'])) {
            $session = ClassSession::with('group')->findOrFail($data['session']); // cambios guardados sin conexión con la versión anterior
            $this->authorizeGroup($session->group);
        } else {
            $group = ClassGroup::findOrFail($data['group']);
            $this->authorizeGroup($group);
            $date = Carbon::parse($data['date']);
            abort_unless($date->dayOfWeekIso === (int) $group->weekday, 404);
            if (! $present && ! ClassSession::findFor($group->id, $date)) {
                return response()->json(['ok' => true, 'kind' => 'regular', 'present' => false]); // nada que desmarcar
            }
            $session = $group->sessionOn($date);
            $session->setRelation('group', $group);
        }
        $student = Student::findOrFail($data['student']);
        $kind = $this->agenda->check($session, $student, $present, Auth::user());

        return response()->json(['ok' => true, 'kind' => $kind, 'present' => $present]);
    }

    /** Buscar alumnos de otras clases (recuperaciones o extras). */
    public function search(Request $request)
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $students = Student::whereIn('status', ['active', 'trial'])
            ->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                ->orWhereRaw(full_name_sql().' like ?', [$like]))
            ->with('level', 'groups')->limit(12)->get();

        return response()->json(['results' => $students->map(fn (Student $s) => [
            'id' => $s->id, 'name' => $s->fullName(), 'level' => $s->level?->name ?? 'Sin nivel',
            'modality' => modality_label($s->modality),
            'groups' => $s->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->implode(', '),
            'credits' => $s->openAbsences()->count(),
        ])]);
    }

    private function authorizeGroup(ClassGroup $group): void
    {
        $user = Auth::user();
        abort_unless($user->isAdmin() || $group->monitor_id === $user->id || $user->role === 'monitor', 403);
    }

    private function date(?string $s): Carbon
    {
        try {
            return $s && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? Carbon::parse($s) : today();
        } catch (\Throwable) {
            return today();
        }
    }
}
