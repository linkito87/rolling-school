<?php

namespace App\Services;

use App\Http\Controllers\Admin\DataReviewController;
use App\Models\ClassGroup;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;

/** Avisos para el equipo: lo que necesita que alguien haga algo. */
class Alerts
{
    /** @return list<array{level:string,key:string,title:string,count:int,url:string,hint:string}> */
    public static function all(): array
    {
        $today = today();
        $out = [];
        $add = function (string $level, string $key, string $title, int $count, string $url, string $hint = '') use (&$out) {
            if ($count > 0) {
                $out[] = compact('level', 'key', 'title', 'count', 'url', 'hint');
            }
        };

        $add('ko', 'unprocessed', 'Cuotas vencidas sin procesar', static::unprocessed()->count(), '/admin/cuotas#sin-procesar',
            'Su día de cobro ya pasó y no se han cobrado. ¿Está activa la tarea programada?');
        $add('ko', 'failed', 'Cobros rechazados', Payment::where('status', 'failed')->count(), '/admin/cuotas#abiertos',
            'Pagos que el banco ha rechazado. Se reintentan solos cada '.config('school.retry_after_days').' días.');
        $add('warn', 'signup_unpaid', 'Inscripciones sin pagar (más de 2 días)', Payment::where('status', 'pending')->where('kind', 'signup')
            ->where('created_at', '<', now()->subDays(2))->count(), '/admin/cuotas#abiertos', 'Reenvía el enlace de pago o anúlalas.');
        $add('warn', 'trial_assign', 'Clases de prueba por asignar', Student::where('status', 'trial')->whereNull('trial_session_id')->count(),
            '/admin#altas', 'Han pagado y esperan que les digas qué día venir.');
        $add('warn', 'trial_done', 'Prueba hecha, falta clase fija', Student::where('status', 'trial')->whereNotNull('trial_session_id')
            ->whereHas('trialSession', fn ($q) => $q->whereDate('date', '<', $today))->count(), '/admin#altas', 'Asígnales nivel y clase fija.');
        $add('warn', 'no_group', 'Alumnos activos sin clase fija', Student::where('status', 'active')->whereDoesntHave('groups')->count(),
            '/admin/alumnos?estado=active&grupo=none');
        $add('warn', 'no_card', 'Cuotas activas sin tarjeta guardada', static::withoutCard()->count(), '/admin/alumnos?estado=active&tarjeta=no',
            'El próximo cobro automático fallará: envíales el enlace para guardar la tarjeta.');
        $add('info', 'card_exp', 'Tarjetas que caducan este mes o el siguiente', static::expiringCards()->count(), '/admin/alumnos?tarjeta=caduca',
            'Pídeles que la cambien en su app, en Mi cuenta.');
        $full = ClassGroup::where('active', true)->withCount('activeStudents')->get()
            ->filter(fn ($g) => $g->capacity && $g->active_students_count > $g->capacity)->count();
        $add('info', 'over', 'Clases por encima del aforo', $full, '/admin/clases');
        // Plazas libres en clases con gente esperando.
        $free = ClassGroup::where('active', true)->has('waitlist')->withCount('activeStudents', 'waitlist')->get()
            ->filter(fn ($g) => $g->active_students_count < $g->capacity);
        $add('info', 'waitlist', 'Plazas libres con gente en lista de espera', (int) $free->sum('waitlist_count'),
            $free->count() === 1 ? '/admin/clases/'.$free->first()->id.'?tab=espera' : '/admin/clases?vista=lista',
            $free->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->take(4)->implode(' · ').($free->count() > 4 ? '…' : ''));
        $add('info', 'review', 'Datos por revisar', DataReviewController::pending(), '/admin/alumnos/revisar',
            'Nombres en mayúsculas, alumnos sin fecha de nacimiento o niveles eliminados que siguen en uso.');
        if (! Billing::stripeConfigured()) {
            $add('ko', 'stripe', 'Stripe sin configurar', 1, '/admin/configuracion?tab=pagos', 'No se puede cobrar con tarjeta.');
        } elseif (! config('services.stripe.webhook_secret')) {
            $add('warn', 'webhook', 'Falta el secreto del webhook de Stripe', 1, '/admin/configuracion?tab=pagos',
                'Sin él, los pagos con verificación del banco tardan en confirmarse.');
        }
        if (config('mail.default') === 'log') {
            $add('warn', 'mail', 'El correo está en modo «log»: no se envía ningún email', 1, '/admin/configuracion?tab=correo');
        }

        return $out;
    }

    public static function count(): int
    {
        return count(array_filter(static::all(), fn ($a) => $a['level'] !== 'info'));
    }

    /** Suscripciones activas cuyo día de cobro ya pasó (el cobro automático no se ha hecho). */
    public static function unprocessed()
    {
        return Subscription::where('status', 'active')->whereNotNull('next_charge_on')->whereDate('next_charge_on', '<', today())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereColumn('ends_on', '>=', 'next_charge_on'))->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled'));
    }

    public static function withoutCard()
    {
        return Subscription::where('status', 'active')
            ->whereHas('student', fn ($q) => $q->where('status', '!=', 'cancelled')->whereHas('guardian', fn ($g) => $g->whereNull('stripe_pm_id')));
    }

    public static function expiringCards()
    {
        $months = [today()->format('m/Y'), today()->addMonthNoOverflow()->format('m/Y')];

        return User::whereIn('card_exp', $months)->whereHas('students', fn ($q) => $q->where('status', '!=', 'cancelled'));
    }

    /** Destinatarios de los avisos al equipo. */
    public static function recipients(): array
    {
        $list = config('school.notify.emails') ?: [];
        if (! $list) {
            $list = array_merge(config('school.admins', []), User::where('role', 'admin')->pluck('email')->all());
        }

        return array_values(array_unique(array_filter(array_map('mb_strtolower', $list))));
    }

    public static function nextBillingDay(?Carbon $today = null): Carbon
    {
        $today ??= today();
        $day = (int) config('school.billing_day');

        return $today->day <= $day ? $today->copy()->day($day) : $today->copy()->addMonthNoOverflow()->day($day);
    }
}
