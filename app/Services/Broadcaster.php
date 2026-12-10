<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\Broadcast;
use App\Models\BroadcastRecipient;
use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisos a varias cuentas. Siempre en dos pasos: primero se prepara un borrador con la lista de destinatarios
 * y, cuando alguien lo revisa y pulsa «Enviar», sale por lotes (desde la propia pantalla o con la tarea programada).
 */
class Broadcaster
{
    public const AUDIENCES = [
        'todos' => 'Todas las familias con alumnos activos', 'clase' => 'Una clase', 'modalidad' => 'Una modalidad',
        'nivel' => 'Un nivel', 'etiqueta' => 'Una etiqueta', 'sin_tarjeta' => 'Cuotas activas sin tarjeta guardada',
    ];

    public function __construct(private LoginService $login) {}

    /**
     * Cuentas a las que llega un aviso según a quién va dirigido.
     *
     * @return array{0: Collection<int, User>, 1: string} [cuentas, descripción]
     */
    public function audience(string $type, ?string $value = null, array $studentIds = []): array
    {
        $students = Student::query()->where('status', '!=', 'cancelled');
        $label = self::AUDIENCES[$type] ?? '';
        switch ($type) {
            case 'clase':
                $group = ClassGroup::with('level')->find((int) $value);
                $students->whereHas('groups', fn ($q) => $q->whereKey((int) $value));
                $label = 'Clase: '.($group?->label() ?? '—');
                break;
            case 'modalidad':
                $students->where('modality', $value);
                $label = modality_label($value);
                break;
            case 'nivel':
                $students->where('level_id', (int) $value);
                $label = 'Nivel: '.(Level::withTrashed()->find((int) $value)?->name ?? '—');
                break;
            case 'etiqueta':
                $students->where('tags', 'like', '%"'.str_replace(['%', '_', '"'], '', (string) $value).'"%');
                $label = 'Etiqueta: '.$value;
                break;
            case 'sin_tarjeta':
                $students->whereHas('subscription', fn ($q) => $q->where('status', 'active'))
                    ->whereHas('guardian', fn ($q) => $q->whereNull('stripe_pm_id'));
                break;
            case 'alumnos':
                $students = Student::query()->whereKey($studentIds);
                $label = count($studentIds).' '.(count($studentIds) === 1 ? 'alumno elegido' : 'alumnos elegidos');
                break;
        }
        $users = User::whereIn('id', $students->select('guardian_id'))->orderBy('name')->get();

        return [$users, $label];
    }

    /** @param Collection<int, User> $users */
    public function draft(string $kind, string $subject, ?string $body, Collection $users, string $audience, ?User $by): Broadcast
    {
        $b = Broadcast::create([
            'kind' => $kind, 'subject' => mb_substr($subject, 0, 190), 'body' => $body, 'audience' => mb_substr($audience, 0, 190),
            'status' => 'draft', 'total' => $users->count(), 'created_by' => $by?->id,
        ]);
        foreach ($users->unique('id') as $u) {
            $b->recipients()->create(['user_id' => $u->id]);
        }

        return $b;
    }

    /** Borrador del aviso «guarda tu tarjeta» para las cuentas sin tarjeta de estos alumnos. */
    public function cardDraft(Collection $users, string $audience, ?User $by): Broadcast
    {
        $users = $users->filter(fn (User $u) => ! $u->hasCard())->values();

        return $this->draft('card', 'Guarda tu tarjeta para las cuotas', null, $users, $audience, $by);
    }

    private function mailFor(Broadcast $b, User $user): Notice
    {
        return $b->kind === 'card'
            ? $this->login->cardNotice($user, 'broadcast')
            : new Notice($b->subject, $b->lines(), url('/app'), 'Abrir mi app', [], 'broadcast');
    }

    /** Lo que recibirá una cuenta (para enseñarlo antes de enviar). */
    public function previewLines(Broadcast $b): array
    {
        return $b->kind === 'card' ? [
            'Hola, todavía no tenemos una tarjeta guardada para cobrar las cuotas de Rolling School.',
            'Las cuotas se cobran solas el día '.config('school.billing_day').' de cada mes. Con este botón entras en tu app y la guardas en un minuto: no se te cobra nada al guardarla.',
            'El enlace sirve una sola vez y caduca en 48 horas. Si prefieres pagar en la escuela, dínoslo y no hace falta que hagas nada.',
        ] : $b->lines();
    }

    public function cta(Broadcast $b): string
    {
        return $b->kind === 'card' ? 'Guardar mi tarjeta' : 'Abrir mi app';
    }

    /** Envía una copia a quien lo está preparando. */
    public function sendTest(Broadcast $b, User $to): void
    {
        $mail = $b->kind === 'card'
            ? new Notice($b->subject, $this->previewLines($b), url('/app/perfil'), $this->cta($b))
            : new Notice($b->subject, $b->lines(), url('/app'), 'Abrir mi app');
        Mail::to($to->email)->send($mail);
    }

    public function start(Broadcast $b, User $by): void
    {
        if ($b->status !== 'draft') {
            return;
        }
        $b->update(['status' => 'sending', 'started_at' => now()]);
        Audit::log('broadcast.send', $b->subject, $b->total.' cuentas · '.$b->audience, $by->id);
    }

    /** Envía el siguiente lote. Devuelve cuántos ha intentado. */
    public function sendBatch(Broadcast $b, int $limit = 8): int
    {
        if ($b->status !== 'sending') {
            return 0;
        }
        // Lo que se quedó a medias en otro lote (p. ej. se cerró la pestaña) vuelve a la cola.
        $b->recipients()->where('status', 'sending')->where('sent_at', '<', now()->subMinutes(3))->update(['status' => 'pending', 'sent_at' => null]);
        $n = 0;
        foreach ($b->recipients()->where('status', 'pending')->with('user')->limit($limit)->get() as $r) {
            // Reserva atómica: la pantalla y la tarea programada pueden coincidir.
            if (BroadcastRecipient::whereKey($r->id)->where('status', 'pending')->update(['status' => 'sending', 'sent_at' => now()]) !== 1) {
                continue;
            }
            $n++;
            try {
                Mail::to($r->user->email)->send($this->mailFor($b, $r->user));
                $r->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
            } catch (Throwable $e) {
                Log::error('Aviso '.$b->id.' a '.$r->user?->email.': '.$e->getMessage());
                $r->update(['status' => 'failed', 'sent_at' => now(), 'error' => mb_substr($e->getMessage(), 0, 250)]);
            }
        }
        $this->refresh($b);

        return $n;
    }

    public function refresh(Broadcast $b): void
    {
        $counts = $b->recipients()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $left = (int) ($counts['pending'] ?? 0) + (int) ($counts['sending'] ?? 0);
        $b->update([
            'sent' => (int) ($counts['sent'] ?? 0), 'failed' => (int) ($counts['failed'] ?? 0),
            'status' => $b->status === 'sending' && $left === 0 ? 'done' : $b->status,
            'finished_at' => $b->status === 'sending' && $left === 0 ? now() : $b->finished_at,
        ]);
    }

    /** Vuelve a poner en cola los que fallaron. */
    public function retryFailed(Broadcast $b): void
    {
        $b->recipients()->where('status', 'failed')->update(['status' => 'pending', 'error' => null, 'sent_at' => null]);
        $b->update(['status' => 'sending', 'finished_at' => null]);
        $this->refresh($b);
    }
}
