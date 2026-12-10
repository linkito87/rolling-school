<?php

namespace App\Services;

use App\Models\Absence;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use Illuminate\Support\Carbon;

/**
 * Asistencia de los alumnos fijos a sus clases. Solo cuentan los días en que el monitor pasó lista:
 * si no la pasó, no se sabe quién vino y ese día no suma ni resta.
 */
class AttendanceStats
{
    /** Faltas sin avisar a partir de las que un alumno sale en «Faltan sin avisar». */
    public const MISSES = 2;

    /** Días sin venir a partir de los que sale en «Hace semanas que no vienen». */
    public const AWAY_DAYS = 21;

    public static function build(int $weeks = 8, ?Carbon $today = null): array
    {
        $today ??= today();
        $from = $today->copy()->subWeeks($weeks);
        $to = $today->copy()->subDay(); // hoy aún puede no haberse pasado lista

        $groups = ClassGroup::where('active', true)->with('level', 'monitor', 'students.subscription', 'students.guardian')->orderBy('weekday')->orderBy('starts_at')->get();
        $sessions = ClassSession::whereIn('class_group_id', $groups->pluck('id'))->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->withCount('attendances')->get()->groupBy('class_group_id');
        $ids = $sessions->flatten()->pluck('id');
        $present = Attendance::whereIn('class_session_id', $ids)->get(['class_session_id', 'student_id'])->groupBy('class_session_id')
            ->map(fn ($rows) => $rows->pluck('student_id')->flip());
        $notified = Absence::whereIn('class_session_id', $ids)->get(['class_session_id', 'student_id'])->groupBy('class_session_id')
            ->map(fn ($rows) => $rows->pluck('student_id')->flip());

        $classes = [];
        $people = []; // por alumno: faltas sin avisar, avisadas, veces que vino
        foreach ($groups as $g) {
            $byDate = ($sessions[$g->id] ?? collect())->keyBy(fn (ClassSession $s) => $s->date->toDateString());
            $held = 0;
            $rolled = 0;
            $expected = 0;
            $came = 0;
            $missed = 0;
            $excused = 0;
            // Una clase nueva no tiene días anteriores a su creación.
            $start = $g->created_at && $g->created_at->gt($from) ? $g->created_at->copy()->startOfDay() : $from;
            foreach ($g->datesBetween($start, $to) as $date) {
                $s = $byDate->get($date->toDateString());
                if ($s?->cancelled || (! $s && Holiday::onDate($date))) {
                    continue;
                }
                $held++;
                if (! $s || ! $s->attendances_count) {
                    continue; // no se pasó lista
                }
                $rolled++;
                foreach ($g->students as $st) {
                    if ($st->status !== 'active' || ($st->pivot->since && Carbon::parse($st->pivot->since)->gt($date)) || $st->isPausedOn($date)) {
                        continue;
                    }
                    $people[$st->id] ??= ['student' => $st, 'group' => $g, 'missed' => 0, 'excused' => 0, 'came' => 0];
                    if (isset($notified[$s->id][$st->id])) {
                        $excused++;
                        $people[$st->id]['excused']++;

                        continue;
                    }
                    $expected++;
                    if (isset($present[$s->id][$st->id])) {
                        $came++;
                        $people[$st->id]['came']++;
                    } else {
                        $missed++;
                        $people[$st->id]['missed']++;
                    }
                }
            }
            $classes[] = [
                'group' => $g, 'held' => $held, 'rolled' => $rolled, 'expected' => $expected, 'came' => $came, 'missed' => $missed, 'excused' => $excused,
                'pct' => $expected ? (int) round($came / $expected * 100) : null,
            ];
        }

        // Última vez que vino cada alumno (a cualquier clase).
        $last = Attendance::query()->join('class_sessions', 'class_sessions.id', '=', 'attendances.class_session_id')
            ->whereIn('attendances.student_id', array_keys($people) ?: [0])->selectRaw('attendances.student_id, max(class_sessions.date) as d')
            ->groupBy('attendances.student_id')->pluck('d', 'student_id')->map(fn ($d) => Carbon::parse($d));

        $missing = collect($people)->filter(fn ($p) => $p['missed'] >= self::MISSES)
            ->map(fn ($p) => $p + ['last' => $last[$p['student']->id] ?? null])
            ->sortByDesc('missed')->values();

        // Sin venir desde hace semanas: solo si en ese tiempo se ha pasado lista en su clase (si no, no se sabe).
        $limit = $today->copy()->subDays(self::AWAY_DAYS);
        $away = collect($people)->filter(function ($p) use ($last, $limit) {
            $seen = $last[$p['student']->id] ?? null;

            return ($p['missed'] + $p['excused']) > 0 && $p['came'] === 0 && (! $seen || $seen->lt($limit));
        })->map(fn ($p) => $p + ['last' => $last[$p['student']->id] ?? null])
            ->sortBy(fn ($p) => $p['last']?->timestamp ?? 0)->values();

        $expected = array_sum(array_column($classes, 'expected'));
        $came = array_sum(array_column($classes, 'came'));

        return [
            'from' => $from, 'to' => $to, 'weeks' => $weeks, 'classes' => $classes, 'missing' => $missing, 'away' => $away,
            'totals' => [
                'pct' => $expected ? (int) round($came / $expected * 100) : null, 'held' => array_sum(array_column($classes, 'held')),
                'rolled' => array_sum(array_column($classes, 'rolled')), 'missed' => array_sum(array_column($classes, 'missed')),
                'excused' => array_sum(array_column($classes, 'excused')),
            ],
        ];
    }
}
