<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Tipo de descuento sobre la cuota: un porcentaje o un importe fijo. Se aplica a mano a cada alumno. */
class Discount extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'percent', 'amount_cents'];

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

    public static function ordered()
    {
        return static::orderBy('name')->get();
    }
}
