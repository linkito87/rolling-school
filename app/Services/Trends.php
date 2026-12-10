<?php

namespace App\Services;

use App\Models\ClassGroup;
use App\Models\Student;
use Illuminate\Support\Carbon;

/** Tendencias del Resumen: altas y bajas por mes y ocupación de cada clase. */
class Trends
{
    /**
     * Altas y bajas de los últimos meses. Un alta cuenta en el mes de su fecha de alta;
     * una baja, en el mes en que se tramitó.
     *
     * @return array{months: array<int, array{label: string, short: string, in: int, out: int}>, in: int, out: int, undated: int}
     */
    public static function joinsAndLeaves(int $months = 12, ?Carbon $today = null): array
    {
        $today ??= today();
        $from = $today->copy()->startOfMonth()->subMonths($months - 1);
        $key = fn ($d) => $d ? Carbon::parse($d)->format('Y-m') : null;

        $in = Student::query()->get(['enrolled_on', 'created_at'])->countBy(fn (Student $s) => $key($s->enrolled_on ?? $s->created_at));
        $out = Student::whereNotNull('cancelled_on')->where('status', 'cancelled')->get(['cancelled_on'])->countBy(fn (Student $s) => $key($s->cancelled_on));

        $rows = [];
        for ($m = $from->copy(); $m->lte($today); $m->addMonth()) {
            $rows[] = [
                'label' => ucfirst(fmt_month($m)), 'short' => mb_substr($m->translatedFormat('M'), 0, 3).($m->month === 1 ? ' '.$m->format('y') : ''),
                'in' => (int) ($in[$m->format('Y-m')] ?? 0), 'out' => (int) ($out[$m->format('Y-m')] ?? 0),
            ];
        }

        return [
            'months' => $rows, 'in' => array_sum(array_column($rows, 'in')), 'out' => array_sum(array_column($rows, 'out')),
            // Bajas de antes de que se guardara la fecha: no se pueden colocar en un mes.
            'undated' => Student::where('status', 'cancelled')->whereNull('cancelled_on')->count(),
        ];
    }

    /** Ocupación de cada clase activa: alumnos fijos sobre el aforo, y gente esperando. */
    public static function occupancy(): array
    {
        return ClassGroup::where('active', true)->with('level')->withCount('activeStudents', 'waitlist')->orderBy('weekday')->orderBy('starts_at')->get()
            ->map(fn (ClassGroup $g) => [
                'id' => $g->id, 'label' => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5),
                'detail' => trim(str_replace('Patinaje ', '', modality_label($g->modality)).' · '.($g->level?->name ?? 'Todos')),
                'n' => $g->active_students_count, 'cap' => (int) $g->capacity, 'waiting' => $g->waitlist_count,
                'pct' => $g->capacity ? (int) round($g->active_students_count / $g->capacity * 100) : 0,
            ])->all();
    }
}
