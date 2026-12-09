<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Absence;
use App\Models\Attendance;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class ExportController extends Controller
{
    private function month(Request $request): array
    {
        $m = preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mes')) ? $request->query('mes') : now()->format('Y-m');
        $start = Carbon::parse($m.'-01')->startOfMonth();

        return [$start, $start->copy()->endOfMonth(), $m];
    }

    public function attendance(Request $request)
    {
        [$from, $to, $m] = $this->month($request);
        $rows = Attendance::with('student.guardian', 'session.group.level')
            ->whereHas('session', fn ($q) => $q->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->get()->sortBy(fn ($a) => $a->session->date->format('Ymd').$a->session->group->starts_at)
            ->map(fn (Attendance $a) => [
                'date' => $a->session->date, 'time' => substr($a->session->group->starts_at, 0, 5),
                'class' => modality_label($a->session->group->modality).' · '.($a->session->group->level?->name ?? 'Todos'),
                'student' => $a->student?->fullName(), 'guardian' => $a->student?->guardian->email,
                'kind' => Attendance::KINDS[$a->kind] ?? $a->kind, 'checked' => $a->checked_at,
            ]);

        return Xlsx::download('asistencia-'.$m, ['date' => 'Fecha', 'time' => 'Hora', 'class' => 'Clase', 'student' => 'Alumno',
            'guardian' => 'Titular', 'kind' => 'Tipo', 'checked' => 'Marcado'], $rows);
    }

    public function absences(Request $request)
    {
        [$from, $to, $m] = $this->month($request);
        $rows = Absence::with('student.guardian', 'session.group', 'recoverySession.group')
            ->whereHas('session', fn ($q) => $q->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->get()->map(fn (Absence $a) => [
                'date' => $a->session?->date, 'student' => $a->student?->fullName(), 'guardian' => $a->student?->guardian->email,
                'until' => $a->recover_until, 'recovery' => $a->recoverySession?->label(),
            ]);

        return Xlsx::download('ausencias-'.$m, ['date' => 'Clase', 'student' => 'Alumno', 'guardian' => 'Titular',
            'until' => 'Recuperar hasta', 'recovery' => 'Recupera en'], $rows);
    }
}
