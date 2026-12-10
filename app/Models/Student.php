<?php

namespace App\Models;

use App\Services\Proration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

class Student extends Model
{
    use SoftDeletes;

    protected $fillable = ['guardian_id', 'is_self', 'first_name', 'last_name', 'birthdate', 'email', 'phone', 'modality',
        'level_id', 'status', 'trial_session_id', 'notes', 'health_notes', 'image_consent',
        'document_type', 'document_number', 'gender', 'enrolled_on', 'contact_first_name', 'contact_last_name', 'contact_phone', 'tags', 'external_ref',
        'cancel_reason', 'cancel_note', 'cancelled_on'];

    public const DOCUMENTS = ['dni' => 'DNI', 'nie' => 'NIE', 'pasaporte' => 'Pasaporte', 'otro' => 'Otro'];

    public const GENDERS = ['femenino' => 'Femenino', 'masculino' => 'Masculino', 'otro' => 'Otro'];

    public const STATUSES = [
        'pending_payment' => 'Pendiente de pago', 'trial' => 'Clase de prueba', 'active' => 'Activo', 'cancelled' => 'De baja',
    ];

    /** Motivos de baja (para saber por qué se van). */
    public const LEAVE_REASONS = [
        'horario' => 'No le encajan los horarios', 'precio' => 'Precio', 'mudanza' => 'Cambio de domicilio', 'salud' => 'Lesión o salud',
        'interes' => 'Ha perdido el interés', 'otra_escuela' => 'Se va a otra escuela', 'temporada' => 'Fin de temporada',
        'impago' => 'Impago', 'otro' => 'Otro motivo',
    ];

    protected function casts(): array
    {
        return ['cancelled_on' => 'date', 'birthdate' => 'date', 'enrolled_on' => 'date', 'is_self' => 'boolean', 'image_consent' => 'boolean', 'tags' => 'array'];
    }

    /** Persona de contacto (nombre y apellidos), si la hay. */
    public function contactName(): ?string
    {
        return trim($this->contact_first_name.' '.$this->contact_last_name) ?: null;
    }

    public function hasTag(string $tag): bool
    {
        return in_array($tag, $this->tags ?? [], true);
    }

    public function documentLabel(): ?string
    {
        return $this->document_number ? (self::DOCUMENTS[$this->document_type] ?? 'Doc.').' '.$this->document_number : null;
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'guardian_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class)->withTrashed();
    }

    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(ClassGroup::class)->withPivot('since')->orderBy('weekday')->orderBy('starts_at');
    }

    public function trialSession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'trial_session_id');
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class)->latest('id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class)->latest('checked_at');
    }

    public function leaveReason(): ?string
    {
        if (! $this->cancel_reason && ! $this->cancel_note) {
            return null;
        }

        return trim((self::LEAVE_REASONS[$this->cancel_reason] ?? '').($this->cancel_note ? ': '.$this->cancel_note : ''), ': ');
    }

    /** Con la cuota en pausa no viene a clase: desde que acaba lo que tiene pagado hasta el mes en que vuelve. */
    public function isPausedOn(Carbon $date): bool
    {
        $sub = $this->subscription;
        if (! $sub || $sub->status !== 'paused') {
            return false;
        }

        return (! $sub->current_period_end || $date->gt($sub->current_period_end)) && (! $sub->paused_until || $date->lt($sub->paused_until));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function age(): ?int
    {
        return $this->birthdate?->age;
    }

    public function isMinor(): bool
    {
        return $this->birthdate !== null && $this->birthdate->age < config('school.adult_age');
    }

    public function statusLabel(): string
    {
        if ($this->status === 'trial') {
            return $this->trial_session_id ? 'Prueba asignada' : 'Prueba por asignar';
        }

        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Recuperaciones disponibles (avisos sin recuperar y en plazo). */
    public function openAbsences()
    {
        return $this->absences()->whereNull('recovery_session_id')->whereDate('recover_until', '>=', today())->with('session.group')->get();
    }

    /** Avisos de ausencia hechos en el mes natural de $date (las cancelaciones de la escuela no cuentan). */
    public function absencesInMonth(Carbon $date): int
    {
        return $this->absences()->where('by_school', false)->whereBetween('created_at', [$date->copy()->startOfMonth(), $date->copy()->endOfMonth()])->count();
    }

    /**
     * Hasta qué día ve la familia sus clases (y puede avisar de que no va): lo que tiene pagado y un mes más,
     * sin pasar del fin de temporada (30 de septiembre) ni de su baja. Nunca menos de tres semanas, salvo por la baja.
     */
    public function classHorizon(): Carbon
    {
        $sub = $this->subscription;
        $paid = $sub?->current_period_end && $sub->current_period_end->gte(today()) ? $sub->current_period_end->copy() : today();
        $to = $paid->addMonthNoOverflow()->endOfMonth()->startOfDay();
        $season = Proration::blockEnd(today(), 12);
        $to = $to->gt($season) ? $season : $to;
        $min = today()->addDays(21);
        $to = $to->lt($min) ? $min : $to;

        return $sub?->ends_on && $sub->ends_on->lt($to) ? $sub->ends_on->copy()->startOfDay() : $to;
    }

    /** Próximas clases (fijas y recuperaciones reservadas) en los próximos $days días, o hasta $until. Nunca más allá de su baja. */
    public function upcomingSessions(int $days = 28, ?Carbon $until = null): array
    {
        $from = today();
        $to = $until ? $until->copy() : today()->addDays($days);
        $leaves = $this->subscription?->ends_on;
        if ($leaves && $leaves->lt($to)) {
            $to = $leaves->copy();
        }
        $out = [];
        if ($this->status === 'active' && $to->gte($from)) {
            $groups = $this->groups()->with('level')->where('active', true)->get();
            // Una consulta por tabla, no una por día: el horizonte puede ser de meses.
            $sessions = ClassSession::whereIn('class_group_id', $groups->pluck('id'))->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()
                ->keyBy(fn (ClassSession $s) => $s->class_group_id.'|'.$s->date->toDateString());
            $holidays = Holiday::where('starts_on', '<=', $to->toDateString())->where('ends_on', '>=', $from->toDateString())->get();
            $absences = $this->absences()->whereIn('class_session_id', $sessions->pluck('id'))->get()->keyBy('class_session_id');
            foreach ($groups as $group) {
                foreach ($group->datesBetween($from, $to) as $date) {
                    if ($this->isPausedOn($date)) {
                        continue;
                    }
                    $key = $date->toDateString();
                    $session = $sessions[$group->id.'|'.$key] ?? null;
                    // En un festivo la clase se crea (ya cancelada) para que se vea en todas partes.
                    if (! $session && $holidays->contains(fn (Holiday $h) => $h->starts_on->toDateString() <= $key && $h->ends_on->toDateString() >= $key)) {
                        $session = $group->sessionOn($date);
                    }
                    $session?->setRelation('group', $group);
                    $out[] = ['group' => $group, 'date' => $date, 'session' => $session, 'kind' => 'regular',
                        'absence' => $session ? ($absences[$session->id] ?? null) : null];
                }
            }
        }
        $recoveries = $this->absences()->whereNotNull('recovery_session_id')->with('recoverySession.group.level')->get();
        foreach ($recoveries as $a) {
            $s = $a->recoverySession;
            if ($s && $s->date->between($from, $to)) {
                $out[] = ['group' => $s->group, 'date' => $s->date, 'session' => $s, 'kind' => 'recovery', 'absence' => $a];
            }
        }
        if ($this->status === 'trial' && $this->trialSession && ! $this->trialSession->date->isBefore($from)) {
            $s = $this->trialSession;
            $out[] = ['group' => $s->group, 'date' => $s->date, 'session' => $s, 'kind' => 'trial', 'absence' => null];
        }
        usort($out, fn ($a, $b) => [$a['date']->timestamp, $a['group']->starts_at] <=> [$b['date']->timestamp, $b['group']->starts_at]);

        return $out;
    }
}
