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

    /** Clases del día: las suyas, menos las que ese día da otro, más las que sustituye. */
    private function groupsFor(Carbon $date)
    {
        $user = Auth::user();
        $all = $user->isAdmin() ? ! request()->query('mias') : (bool) request()->query('todas');
        $subs = ClassSession::with('substitute')->where('date', $date->toDateString())->whereNotNull('substitute_id')->get()->keyBy('class_group_id');

        $groups = ClassGroup::where('active', true)->with('level', 'monitor')->where('weekday', $date->dayOfWeekIso)->orderBy('starts_at')->get()
            ->each(fn (ClassGroup $g) => $g->setRelation('substitute', $subs->get($g->id)?->substitute));

        return $all ? $groups : $groups->filter(fn (ClassGroup $g) => $g->substitute ? $g->substitute->id === $user->id : $g->monitor_id === $user->id)->values();
    }

    public function index(Request $request)
    {
        $date = $this->date($request->query('fecha'));
        $rows = $this->groupsFor($date)->map(function (ClassGroup $g) use ($date) {
            $session = ClassSession::findFor($g->id, $date);

            return ['group' => $g, 'session' => $session, 'substitute' => $g->substitute,
                'expected' => $session ? count(array_filter($this->agenda->roster($session), fn ($r) => ! $r['notified'])) : $g->activeStudents()->count(),
                'checked' => $session ? $session->attendances()->count() : 0];
        });

        return view('monitor.index', ['title' => 'Mis clases', 'date' => $date, 'rows' => $rows]);
    }

    public function session(int $group, string $date)
    {
        $group = ClassGroup::with('level')->findOrFail($group);
        $this->authorizeGroup($group);
        $date = Carbon::parse($date);
        abort_unless($date->dayOfWeekIso === (int) $group->weekday, 404);
        $session = $group->sessionOn($date);
        $session->setRelation('group', $group);
        $session->load('substitute');

        return view('monitor.session', ['title' => $group->label(false), 'group' => $group, 'session' => $session, 'roster' => $this->agenda->roster($session)]);
    }

    public function check(Request $request)
    {
        $data = $request->validate(['session' => 'required|integer', 'student' => 'required|integer', 'present' => 'required|boolean']);
        $session = ClassSession::with('group')->findOrFail($data['session']);
        $this->authorizeGroup($session->group);
        $student = Student::findOrFail($data['student']);
        $kind = $this->agenda->check($session, $student, (bool) $data['present'], Auth::user());

        return response()->json(['ok' => true, 'kind' => $kind, 'present' => (bool) $data['present']]);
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
