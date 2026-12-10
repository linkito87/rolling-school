<?php

namespace App\Models;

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

    /** Próximas clases (fijas y recuperaciones reservadas) en los próximos $days días. */
    public function upcomingSessions(int $days = 28): array
    {
        $from = today();
        $to = today()->addDays($days);
        $out = [];
        if ($this->status === 'active') {
            foreach ($this->groups()->with('level')->where('active', true)->get() as $group) {
                foreach ($group->datesBetween($from, $to) as $date) {
                    if ($this->isPausedOn($date)) {
                        continue;
                    }
                    $session = ClassSession::findFor($group->id, $date);
                    $out[] = ['group' => $group, 'date' => $date, 'session' => $session, 'kind' => 'regular',
                        'absence' => $session ? $this->absences()->where('class_session_id', $session->id)->first() : null];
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
