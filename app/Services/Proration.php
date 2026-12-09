<?php

namespace App\Services;

use Illuminate\Support\Carbon;

/**
 * Prorrateo por semanas: un mes tiene tantas semanas como semanas naturales (lunes a domingo) toca.
 * Quien se apunta paga las semanas que quedan desde la suya (incluida) hasta fin de mes.
 * Ej.: diciembre 2026 toca 5 semanas; quien entra el día 16 (3.ª semana) paga 3/5 de la cuota mensual.
 */
class Proration
{
    /** Semanas naturales que toca el mes de $date. */
    public static function weeksInMonth(Carbon $date): int
    {
        return static::weeksBetween($date->copy()->startOfMonth(), $date->copy()->endOfMonth());
    }

    /** Semanas que quedan en el mes contando la de $date. */
    public static function remainingWeeks(Carbon $date): int
    {
        return static::weeksBetween($date->copy(), $date->copy()->endOfMonth());
    }

    private static function weeksBetween(Carbon $from, Carbon $to): int
    {
        $a = $from->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
        $b = $to->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();

        return (int) round($a->diffInDays($b) / 7) + 1;
    }

    /** Parte proporcional de la cuota mensual equivalente para lo que queda del mes. */
    public static function amount(int $periodCents, int $periodMonths, Carbon $date): int
    {
        $monthly = $periodCents / max(1, $periodMonths);

        return (int) round($monthly * static::remainingWeeks($date) / static::weeksInMonth($date));
    }

    public static function label(Carbon $date): string
    {
        return static::remainingWeeks($date).'/'.static::weeksInMonth($date).' semanas de '.fmt_month($date);
    }
}
