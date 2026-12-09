<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Support\Carbon;

/** Cifras de dinero del resumen: lo cobrado, lo devuelto y lo previsto. */
class Finance
{
    /** Cobrado, devuelto y neto de un mes. */
    public static function month(Carbon $month): array
    {
        $range = [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()];
        $collected = (int) Payment::whereIn('status', ['paid', 'refunded'])->whereBetween('paid_at', $range)->sum('amount_cents');
        $refunded = (int) Payment::where('refunded_cents', '>', 0)->whereBetween('refunded_at', $range)->sum('refunded_cents');

        return ['collected' => $collected, 'refunded' => $refunded, 'net' => $collected - $refunded];
    }

    /** Cuotas que se cobrarán en un mes (suscripciones activas con su día de cobro ese mes). */
    public static function forecastMonth(Carbon $month): array
    {
        $subs = Subscription::where('status', 'active')->whereNotNull('next_charge_on')
            ->whereBetween('next_charge_on', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereColumn('ends_on', '>=', 'next_charge_on'))
            ->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled'))->get();

        return ['amount' => (int) $subs->sum('amount_cents'), 'count' => $subs->count()];
    }

    /** Temporada (1 de octubre a 30 de septiembre) que contiene la fecha. */
    public static function season(?Carbon $today = null): array
    {
        $today ??= today();
        $start = $today->month >= 10 ? $today->copy()->setDate($today->year, 10, 1) : $today->copy()->setDate($today->year - 1, 10, 1);
        $end = $start->copy()->addYear()->subDay();

        $paid = Payment::whereIn('status', ['paid', 'refunded'])->whereBetween('paid_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()]);
        $collected = (int) (clone $paid)->sum('amount_cents') - (int) (clone $paid)->sum('refunded_cents');
        $open = (int) Payment::whereIn('status', ['pending', 'failed'])->sum('amount_cents');

        // Cuotas futuras de las altas actuales hasta el final de la temporada.
        $projected = 0;
        $subs = Subscription::where('status', 'active')->whereNotNull('next_charge_on')
            ->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled'))->get();
        foreach ($subs as $sub) {
            $periodStart = $sub->next_charge_on->copy()->startOfMonth();
            while ($periodStart->lte($end)) {
                if ($sub->ends_on && $sub->ends_on->lt($periodStart)) {
                    break;
                }
                $projected += $sub->amount_cents;
                $periodStart->addMonthsNoOverflow($sub->months());
            }
        }

        return [
            'label' => $start->year.'/'.substr((string) ($start->year + 1), -2), 'start' => $start, 'end' => $end,
            'collected' => $collected, 'open' => $open, 'projected' => $projected, 'total' => $collected + $open + $projected,
            'students' => $subs->count(),
        ];
    }
}
