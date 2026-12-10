<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MailLog;
use App\Models\Payment;
use App\Models\Student;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/** Historial de un alumno: todo lo que le ha pasado, de lo más reciente a lo más antiguo. */
class Timeline
{
    public const KINDS = ['alta' => 'Alta', 'cambio' => 'Cambio', 'pago' => 'Pago', 'ausencia' => 'Ausencia', 'email' => 'Email'];

    /** @return Collection<int, array{at: CarbonInterface, kind: string, title: string, detail: ?string, by: ?string, url: ?string}> */
    public static function for(Student $student, int $limit = 150): Collection
    {
        $out = collect();
        $add = function ($at, string $kind, string $title, ?string $detail = null, ?string $by = null, ?string $url = null) use ($out) {
            if ($at) {
                $out->push(compact('at', 'kind', 'title', 'detail', 'by', 'url'));
            }
        };

        $add($student->created_at, 'alta', 'Alta en la plataforma',
            $student->enrolled_on && ! $student->enrolled_on->isSameDay($student->created_at) ? 'En la escuela desde el '.fmt_date($student->enrolled_on) : null);

        foreach (AuditLog::with('user')->where('student_id', $student->id)->latest('id')->limit($limit)->get() as $l) {
            $add($l->created_at, 'cambio', $l->label(), $l->details, $l->user?->displayName());
        }

        $payments = Payment::where('user_id', $student->guardian_id)->whereHas('items', fn ($q) => $q->where('student_id', $student->id))
            ->with('items', 'collector')->latest('id')->limit($limit)->get();
        foreach ($payments as $p) {
            $what = (Payment::KINDS[$p->kind] ?? 'Pago').' · '.money($p->amount_cents);
            $url = '/admin/pagos/'.$p->id;
            if (in_array($p->status, ['paid', 'refunded'], true)) {
                $add($p->paid_at, 'pago', 'Pagado: '.$what, $p->summary().($p->number ? ' · recibo '.$p->number : '').($p->method ? ' · '.$p->method : ''), $p->collector?->displayName(), $url);
                if ($p->refunded_at) {
                    $add($p->refunded_at, 'pago', 'Devolución de '.money((int) $p->refunded_cents), $p->refund_reason, null, $url);
                }
            } else {
                $add($p->created_at, 'pago', $p->statusLabel().': '.$what, $p->summary().($p->failure_message ? ' · '.$p->failure_message : ''), null, $url);
            }
        }

        foreach ($student->absences()->with('session.group', 'recoverySession.group')->limit($limit)->get() as $a) {
            $add($a->created_at, 'ausencia', ($a->by_school ? 'Clase cancelada por la escuela: ' : 'Avisa de que no viene: ').$a->session?->label(),
                $a->recoverySession ? 'Recupera el '.$a->recoverySession->label() : ($a->isOpen() ? 'Puede recuperarla hasta el '.fmt_date($a->recover_until) : 'Sin recuperar'));
        }

        foreach (MailLog::where('user_id', $student->guardian_id)->latest('id')->limit($limit)->get() as $m) {
            $add($m->created_at, 'email', $m->subject, 'A '.$m->email.($m->test ? ' · modo test: no llegó a la familia' : ''));
        }

        return $out->sortByDesc(fn ($e) => $e['at']->getTimestamp())->take($limit)->values();
    }
}
