<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $fillable = ['student_id', 'weekly', 'period', 'amount_cents', 'status',
        'current_period_start', 'current_period_end', 'next_charge_on', 'ends_on', 'billing_mode'];

    public const MODES = ['card' => 'Tarjeta (cobro automático)', 'manual' => 'Manual (efectivo o transferencia)'];

    public const STATUSES = [
        'incomplete' => 'Pendiente de pago', 'active' => 'Activa', 'past_due' => 'Impagada',
        'paused' => 'Pausada', 'cancelled' => 'De baja',
    ];

    protected function casts(): array
    {
        return ['current_period_start' => 'date', 'current_period_end' => 'date', 'next_charge_on' => 'date', 'ends_on' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function months(): int
    {
        return config('school.periods')[$this->period] ?? 1;
    }

    public function planLabel(): string
    {
        return $this->weekly.' '.($this->weekly == 1 ? 'clase' : 'clases').'/semana · '.(config('school.period_labels')[$this->period] ?? $this->period);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }
}
