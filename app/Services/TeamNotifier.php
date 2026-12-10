<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Emails al equipo de la escuela (no a las familias). Nunca rompen el flujo que los llama. */
class TeamNotifier
{
    public static function send(string $title, array $lines, string $path, string $cta): bool
    {
        $to = Alerts::recipients();
        if (! $to) {
            return false;
        }
        try {
            Mail::to($to)->send(new Notice($title, $lines, url($path), $cta));

            return true;
        } catch (Throwable $e) {
            Log::warning('Aviso al equipo no enviado: '.$e->getMessage());

            return false;
        }
    }

    public static function signupPaid(Payment $payment): void
    {
        if (! config('school.notify.signup')) {
            return;
        }
        $payment->loadMissing('items.student', 'user');
        $students = $payment->items->pluck('student')->filter()->unique('id');
        $lines = [
            $payment->user->displayName().' ('.$payment->user->email.') ha pagado '.money($payment->amount_cents).'.',
        ];
        foreach ($students as $s) {
            $lines[] = '• '.$s->fullName().' · '.modality_label($s->modality).($s->age() !== null ? ' · '.$s->age().' años' : '');
        }
        $lines[] = 'Falta asignarle una clase de prueba.';
        static::send('Nueva inscripción: '.$students->map->fullName()->implode(', '), $lines, '/admin', 'Asignar clase de prueba');
    }

    public static function chargeFailed(Payment $payment, string $message): void
    {
        if (! config('school.notify.failed')) {
            return;
        }
        static::send('Cobro rechazado: '.$payment->user->displayName(), [
            money($payment->amount_cents).' · '.$payment->summary(),
            'Motivo: '.$message,
            'Le hemos enviado un enlace para pagar con otra tarjeta. Si no paga, se reintentará en '.config('school.retry_after_days').' días.',
        ], '/admin/cuotas', 'Ver cuotas');
    }

    /** Una familia tramita una baja desde la app ($end: último día de clase; null si es inmediata) o la anula. */
    public static function leave(Student $student, ?Carbon $end, bool $undone = false): void
    {
        if (! config('school.notify.leave')) {
            return;
        }
        $account = $student->guardian;
        $lines = [$account->displayName().' ('.$account->email.') lo ha hecho desde la app.'];
        if ($undone) {
            $lines[] = 'Sigue en la escuela: el próximo cobro es el '.fmt_date($student->subscription?->next_charge_on).'.';
        } else {
            $lines[] = $end ? 'Último día de clase: '.fmt_date($end).'. No se cobrarán más cuotas.' : 'La baja es desde hoy: no le quedaba nada pagado.';
            $lines[] = 'Motivo: '.($student->leaveReason() ?: 'no lo ha indicado').'.';
        }
        static::send(($undone ? 'Baja anulada: ' : 'Baja pedida: ').$student->fullName(), $lines, '/admin/alumnos/'.$student->id.'?tab=pagos', 'Abrir su ficha');
    }

    /** Resumen diario. Devuelve false si no había nada que contar. */
    public static function digest(): bool
    {
        if (! config('school.notify.digest')) {
            return false;
        }
        $alerts = Alerts::all();
        $yesterday = [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()];
        $paid = Payment::where('status', 'paid')->whereBetween('paid_at', $yesterday);
        $signups = (clone $paid)->where('kind', 'signup')->count();
        if (! $alerts && ! $signups) {
            return false;
        }
        $lines = [];
        if ($signups || $paid->count()) {
            $lines[] = 'Ayer: '.$signups.' '.($signups === 1 ? 'inscripción nueva' : 'inscripciones nuevas').' y '
                .money((int) (clone $paid)->sum('amount_cents')).' cobrados.';
        }
        foreach ($alerts as $a) {
            $lines[] = '• '.$a['title'].(in_array($a['key'], ['stripe', 'webhook', 'mail'], true) ? '' : ': '.$a['count']);
        }

        return static::send('Resumen de la escuela · '.fmt_date(today()), $lines, '/admin', 'Abrir el admin');
    }
}
