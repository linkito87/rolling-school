<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Prorrateo por semanas naturales (lunes a domingo) dentro del bloque de cobro en curso:
 *  - mensual: el mes natural;
 *  - trimestral: el trimestre natural (ene–mar, abr–jun, jul–sep, oct–dic);
 *  - anual: el curso, del 1 de octubre al 30 de septiembre.
 * Quien se apunta paga las semanas que quedan del bloque (incluida la suya) y desde el
 * siguiente bloque se le cobra la cuota entera el día de cobro.
 * Ej.: trimestral de 138 € contratada el 10 de febrero de 2027 → bloque ene–mar (13 semanas),
 * quedan 8 → 138 × 8/13; el 5 de abril se cobra el trimestre abr–jun completo.
 */
class Proration
{
    /** Primer día del bloque de $months meses que contiene $date. */
    public static function blockStart(Carbon $date, int $months): Carbon
    {
        $d = $date->copy()->startOfDay();

        return match (true) {
            $months >= 12 => $d->month >= 10 ? $d->setDate($d->year, 10, 1) : $d->setDate($d->year - 1, 10, 1),
            $months >= 3 => $d->startOfQuarter(),
            default => $d->startOfMonth(),
        };
    }

    /** Último día del bloque de $months meses que contiene $date. */
    public static function blockEnd(Carbon $date, int $months): Carbon
    {
        return static::blockStart($date, $months)->addMonthsNoOverflow(max(1, $months) - 1)->endOfMonth()->startOfDay();
    }

    /** Semanas naturales que toca el bloque. */
    public static function weeksInBlock(Carbon $date, int $months = 1): int
    {
        return static::weeksBetween(static::blockStart($date, $months), static::blockEnd($date, $months));
    }

    /** Semanas que quedan en el bloque contando la de $date. */
    public static function remainingWeeks(Carbon $date, int $months = 1): int
    {
        return static::weeksBetween($date->copy(), static::blockEnd($date, $months));
    }

    public static function weeksInMonth(Carbon $date): int
    {
        return static::weeksInBlock($date, 1);
    }

    private static function weeksBetween(Carbon $from, Carbon $to): int
    {
        $a = $from->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $b = $to->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();

        return (int) round($a->diffInDays($b) / 7) + 1;
    }

    /** Parte proporcional de la cuota del periodo para lo que queda de su bloque. */
    public static function amount(int $periodCents, int $periodMonths, Carbon $date): int
    {
        return (int) round($periodCents * static::remainingWeeks($date, $periodMonths) / static::weeksInBlock($date, $periodMonths));
    }

    /** Ej.: «3/5 semanas de diciembre 2026» o «8/13 semanas de enero – marzo 2027». */
    public static function label(Carbon $date, int $months = 1): string
    {
        $start = static::blockStart($date, $months);
        $end = static::blockEnd($date, $months);
        $span = $months <= 1 ? fmt_month($start) : fmt_month($start).' – '.fmt_month($end);

        return static::remainingWeeks($date, $months).'/'.static::weeksInBlock($date, $months).' semanas de '.$span;
    }

    /** Datos para el resumen de la inscripción, por periodo. */
    public static function summary(Carbon $date): array
    {
        $out = [];
        foreach (config('school.periods') as $period => $months) {
            $out[$period] = [
                'remaining' => static::remainingWeeks($date, $months),
                'weeks' => static::weeksInBlock($date, $months),
                'label' => static::label($date, $months),
                'next' => fmt_date(static::blockEnd($date, $months)->addDay()->day((int) config('school.billing_day'))),
            ];
        }

        return $out;
    }
}
