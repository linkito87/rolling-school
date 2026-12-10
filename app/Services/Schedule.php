<?php

namespace App\Services;

use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** Datos del calendario de clases (vista semana y mes) para el panel. */
class Schedule
{
    /** Clases activas (opcionalmente de una modalidad). */
    public function groups(?string $modality = null): Collection
    {
        return ClassGroup::where('active', true)->with('level', 'monitor')->withCount('activeStudents')
            ->when($modality, fn ($q) => $q->where('modality', $modality))
            ->orderBy('starts_at')->get();
    }

    /** Festivos que tocan el rango. */
    public function holidays(Carbon $from, Carbon $to): Collection
    {
        return Holiday::where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->orderBy('starts_on')->get();
    }

    /**
     * Una "ocurrencia": una clase en una fecha concreta, con su estado.
     *
     * @return array{group: ClassGroup, date: Carbon, state: string, reason: ?string, holiday: ?Holiday, booked: int, start: int, end: int}
     */
    private function occurrence(ClassGroup $g, Carbon $date, Collection $sessions, Collection $holidays): array
    {
        $holiday = $holidays->first(fn (Holiday $h) => $date->between($h->starts_on, $h->ends_on));
        /** @var ?ClassSession $session */
        $session = $sessions->get($g->id.'|'.$date->toDateString());
        $state = $holiday ? 'holiday' : ($session?->cancelled ? 'cancelled' : 'on');
        $booked = $g->active_students_count;
        if ($session && $state === 'on') {
            $session->setRelation('group', $g);
            $booked = $session->occupied();
        }
        [$h1, $m1] = array_map('intval', explode(':', $g->starts_at));
        [$h2, $m2] = array_map('intval', explode(':', $g->ends_at));

        return [
            'group' => $g, 'date' => $date->copy(), 'state' => $state, 'booked' => $booked,
            'reason' => $holiday?->name ?? $session?->cancel_reason, 'holiday' => $holiday,
            'monitor' => $session?->substitute ?? $g->monitor, 'substituted' => (bool) $session?->substitute,
            'start' => $h1 * 60 + $m1, 'end' => $h2 * 60 + $m2,
        ];
    }

    /** Sesiones ya creadas del rango, indexadas por "grupo|fecha". */
    private function sessions(Carbon $from, Carbon $to): Collection
    {
        return ClassSession::with('substitute')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
            ->keyBy(fn (ClassSession $s) => $s->class_group_id.'|'.$s->date->toDateString());
    }

    /** Semana (lunes a domingo) con las clases colocadas por hora y carriles si se solapan. */
    public function week(Carbon $any, ?string $modality = null): array
    {
        $from = $any->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $to = $from->copy()->addDays(6);
        $groups = $this->groups($modality);
        $holidays = $this->holidays($from, $to);
        $sessions = $this->sessions($from, $to);

        $min = 16 * 60;
        $max = 21 * 60;
        foreach ($groups as $g) {
            $o = $this->occurrence($g, $from, collect(), collect());
            $min = min($min, intdiv($o['start'], 60) * 60);
            $max = max($max, (int) ceil($o['end'] / 60) * 60);
        }

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $items = [];
            foreach ($groups->where('weekday', $d->dayOfWeekIso) as $g) {
                $items[] = $this->occurrence($g, $d, $sessions, $holidays);
            }
            $days[] = [
                'date' => $d->copy(), 'items' => $this->lanes($items),
                'holiday' => $holidays->first(fn (Holiday $h) => $d->between($h->starts_on, $h->ends_on)),
            ];
        }

        return ['from' => $from, 'to' => $to, 'days' => $days, 'min' => $min, 'max' => $max, 'holidays' => $holidays];
    }

    /** Mes en rejilla de semanas completas (lunes a domingo). */
    public function month(Carbon $any, ?string $modality = null): array
    {
        $first = $any->copy()->startOfMonth();
        $from = $first->copy()->startOfWeek(Carbon::MONDAY);
        $to = $any->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)->startOfDay();
        $groups = $this->groups($modality);
        $holidays = $this->holidays($from, $to);
        $sessions = $this->sessions($from, $to);

        $weeks = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $items = [];
            foreach ($groups->where('weekday', $d->dayOfWeekIso) as $g) {
                $items[] = $this->occurrence($g, $d, $sessions, $holidays);
            }
            usort($items, fn ($a, $b) => $a['start'] <=> $b['start']);
            $weeks[intdiv($from->diffInDays($d), 7)][] = [
                'date' => $d->copy(), 'items' => $items, 'out' => $d->month !== $first->month,
                'holiday' => $holidays->first(fn (Holiday $h) => $d->between($h->starts_on, $h->ends_on)),
            ];
        }

        return ['first' => $first, 'from' => $from, 'to' => $to, 'weeks' => $weeks, 'holidays' => $holidays];
    }

    /** Reparte en carriles las clases que se solapan en el mismo día. */
    private function lanes(array $items): array
    {
        usort($items, fn ($a, $b) => [$a['start'], $a['end']] <=> [$b['start'], $b['end']]);
        $clusters = [];
        $current = [];
        $clusterEnd = -1;
        foreach ($items as $it) {
            if ($current && $it['start'] >= $clusterEnd) {
                $clusters[] = $current;
                $current = [];
            }
            $current[] = $it;
            $clusterEnd = max($clusterEnd, $it['end']);
        }
        if ($current) {
            $clusters[] = $current;
        }
        $out = [];
        foreach ($clusters as $cluster) {
            $laneEnds = [];
            foreach ($cluster as &$it) {
                $lane = 0;
                while (isset($laneEnds[$lane]) && $laneEnds[$lane] > $it['start']) {
                    $lane++;
                }
                $laneEnds[$lane] = $it['end'];
                $it['lane'] = $lane;
            }
            unset($it);
            foreach ($cluster as $it) {
                $it['lanes'] = count($laneEnds);
                $out[] = $it;
            }
        }

        return $out;
    }
}
