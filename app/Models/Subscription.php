<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class Subscription extends Model
{
    protected $fillable = ['student_id', 'weekly', 'period', 'amount_cents', 'status',
        'current_period_start', 'current_period_end', 'next_charge_on', 'ends_on', 'billing_mode',
        'discount_id', 'base_cents', 'discount_until', 'paused_until', 'pause_reason', 'next_period'];

    public const MODES = ['card' => 'Tarjeta (cobro automático)', 'manual' => 'Manual (efectivo o transferencia)'];

    public const STATUSES = [
        'incomplete' => 'Pendiente de pago', 'active' => 'Activa', 'past_due' => 'Impagada',
        'paused' => 'Pausada', 'cancelled' => 'De baja',
    ];

    protected function casts(): array
    {
        return ['current_period_start' => 'date', 'current_period_end' => 'date', 'next_charge_on' => 'date', 'ends_on' => 'date',
            'discount_until' => 'date', 'paused_until' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class)->withTrashed();
    }

    /** Tarifa sin descuento. */
    public function baseCents(): int
    {
        return (int) ($this->discount_id ? ($this->base_cents ?? $this->amount_cents) : $this->amount_cents);
    }

    /** Pone (o quita, con null) un descuento sobre la tarifa, sin mirar si le quedan usos: eso lo decide Discount::assignTo(). $baseCents: tarifa nueva, si cambia a la vez. */
    public function setDiscount(?Discount $discount, ?Carbon $until = null, ?int $baseCents = null, string $source = 'team'): void
    {
        $base = $baseCents ?? $this->baseCents();
        // Cada alumno cuenta como un uso, una sola vez: volver a ponérselo no gasta otro.
        if ($discount && (int) $this->discount_id !== (int) $discount->id && ! $discount->uses()->where('student_id', $this->student_id)->exists()) {
            $discount->uses()->create(['student_id' => $this->student_id, 'source' => $source]);
            $discount->increment('times_used');
        }
        // El de una sola vez no tiene fecha de fin: se quita solo al hacer el siguiente cobro.
        $until = $discount?->isOnce() ? null : $until;
        $this->update($discount
            ? ['discount_id' => $discount->id, 'base_cents' => $base, 'amount_cents' => $discount->apply($base), 'discount_until' => $until]
            : ['discount_id' => null, 'base_cents' => null, 'amount_cents' => $base, 'discount_until' => null]);
        $this->unsetRelation('discount');
    }

    /** Tarifa vigente para su modalidad, clases y forma de pago (null si no hay ninguna definida). */
    public function listCents(?int $weekly = null, ?string $period = null): ?int
    {
        return Price::for($this->student->modality, (int) ($weekly ?? $this->weekly), $period ?? $this->period)?->amount_cents;
    }

    /** Pone la cuota en la tarifa vigente, con su descuento encima. Devuelve si ha cambiado algo. */
    public function reprice(): bool
    {
        $list = $this->listCents();
        if ($list === null || $list === $this->baseCents()) {
            return false;
        }
        $this->update($this->discount_id && $this->discount
            ? ['base_cents' => $list, 'amount_cents' => $this->discount->apply($list)]
            : ['amount_cents' => $list]);

        return true;
    }

    /** Tiene pendiente un descuento de una sola vez (se usará en el próximo cobro). */
    public function hasOnceDiscount(): bool
    {
        return $this->discount_id && $this->discount?->isOnce();
    }

    /** Cuota que tendría con otra forma de pago: la tarifa vigente y, encima, su descuento recurrente. */
    public function quote(string $period): ?int
    {
        $price = Price::for($this->student->modality, (int) $this->weekly, $period);
        if (! $price) {
            return null;
        }

        return $this->discount_id && $this->discount && ! $this->discount->isOnce() ? $this->discount->apply($price->amount_cents) : $price->amount_cents;
    }

    public function isPaused(): bool
    {
        return $this->status === 'paused';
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
