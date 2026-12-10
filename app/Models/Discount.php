<?php

namespace App\Models;

use App\Services\Proration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Tipo de descuento sobre la cuota: un porcentaje o un importe fijo, recurrente (todas las cuotas hasta que se quite)
 * o de una sola vez (solo el próximo cobro). Se aplica a mano: en el alta, en la ficha o a varios alumnos a la vez.
 * En cuanto alguien lo ha usado ya no se puede editar: se crea otro y este se elimina.
 */
class Discount extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'percent', 'amount_cents', 'duration'];

    public const DURATIONS = ['forever' => 'Recurrente', 'once' => 'Una sola vez'];

    public function isOnce(): bool
    {
        return $this->duration === 'once';
    }

    public function isUsed(): bool
    {
        return $this->times_used > 0;
    }

    /** «todas las cuotas» o «solo el próximo cobro». */
    public function durationHint(): string
    {
        return $this->isOnce() ? 'solo el próximo cobro' : 'todas las cuotas';
    }

    /** Para elegirlo en un desplegable: «Hermanos (−10 %) · todas las cuotas». */
    public function optionLabel(): string
    {
        return $this->label().' · '.$this->durationHint();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function valueLabel(): string
    {
        return $this->percent !== null ? '−'.$this->percent.' %' : '−'.money((int) $this->amount_cents);
    }

    public function label(): string
    {
        return $this->name.' ('.$this->valueLabel().')';
    }

    /** Cuota que queda al aplicar el descuento a una tarifa. */
    public function apply(int $baseCents): int
    {
        $off = $this->percent !== null ? (int) round($baseCents * $this->percent / 100) : (int) $this->amount_cents;

        return max(0, $baseCents - $off);
    }

    /**
     * Primer pago de un alta (parte proporcional de la cuota). El recurrente se prorratea con la cuota;
     * el de una sola vez en euros se resta entero del primer pago.
     */
    public function applyToFirst(int $baseCents, int $months, Carbon $date): int
    {
        if ($this->isOnce() && $this->percent === null) {
            return max(0, Proration::amount($baseCents, $months, $date) - (int) $this->amount_cents);
        }

        return Proration::amount($this->apply($baseCents), $months, $date);
    }

    public static function ordered()
    {
        return static::orderBy('name')->get();
    }
}
