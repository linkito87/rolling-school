<?php

namespace App\Models;

use App\Services\Proration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tipo de descuento sobre la cuota: un porcentaje o un importe fijo, recurrente (todas las cuotas hasta que se quite)
 * o de una sola vez (solo el próximo cobro). Se aplica a mano: en el alta, en la ficha o a varios alumnos a la vez.
 * En cuanto alguien lo ha usado ya no se cambia lo que descuenta: se crea otro y este se elimina.
 *
 * Quién puede usarlo: con código, lo escribe la familia al inscribirse o en su app (y el equipo también puede ponerlo),
 * hasta agotar sus usos si tiene un máximo; sin código, solo lo asigna el equipo y no hay límite de usos.
 */
class Discount extends Model
{
    use SoftDeletes;

    protected $fillable = ['name', 'percent', 'amount_cents', 'duration', 'code', 'max_uses'];

    public const DURATIONS = ['forever' => 'Recurrente', 'once' => 'Una sola vez'];

    public function isOnce(): bool
    {
        return $this->duration === 'once';
    }

    public function isUsed(): bool
    {
        return $this->times_used > 0;
    }

    /** Sin código: solo lo asigna el equipo, a quien quiera y sin límite de usos. */
    public function isManual(): bool
    {
        return $this->code === null || $this->code === '';
    }

    /** Usos que le quedan; null si no tiene límite. */
    public function usesLeft(): ?int
    {
        return $this->isManual() || $this->max_uses === null ? null : max(0, (int) $this->max_uses - (int) $this->times_used);
    }

    public function isSpent(): bool
    {
        return $this->usesLeft() === 0;
    }

    /** «3 de 10 usos», «3 usos, sin límite» o «Sin usar». */
    public function usesLabel(): string
    {
        $n = (int) $this->times_used;
        if (! $this->isManual() && $this->max_uses !== null) {
            return $n.' de '.$this->max_uses.' '.((int) $this->max_uses === 1 ? 'uso' : 'usos');
        }

        return $n ? $n.' '.($n === 1 ? 'uso' : 'usos').($this->isManual() ? '' : ', sin límite') : ($this->isManual() ? 'Sin usar' : 'Sin usar, sin límite');
    }

    /** Un código se guarda en mayúsculas y sin espacios: «verano 26» y «VERANO26» son el mismo. */
    public static function normalizeCode(?string $code): string
    {
        return mb_strtoupper(preg_replace('/\s+/u', '', (string) $code));
    }

    /** El descuento en vigor con ese código, si existe. */
    public static function byCode(?string $code): ?self
    {
        $code = static::normalizeCode($code);

        return $code === '' ? null : static::where('code', $code)->first();
    }

    public function uses(): HasMany
    {
        return $this->hasMany(DiscountUse::class);
    }

    /**
     * Por qué no se le puede poner a este alumno (null si se puede). La familia no repite código ni lo junta con otro
     * descuento; el equipo solo topa con el máximo de usos. Volver a ponérselo a quien ya lo usó no gasta otro uso.
     */
    public function refusalFor(Student $student, bool $byFamily = false): ?string
    {
        $already = $this->uses()->where('student_id', $student->id)->exists();
        $current = $student->subscription?->discount_id ? $student->subscription->discount : null;
        if ($byFamily) {
            if ($this->trashed() || $this->isManual()) {
                return 'Ese código no existe o ya no se puede usar.';
            }
            if ($already) {
                return 'Este código ya se ha usado para '.$student->first_name.'.';
            }
            if ($current) {
                return $student->first_name.' ya tiene el descuento '.$current->label().': no se pueden juntar dos.';
            }
        }
        if (! $already && $this->isSpent()) {
            return $byFamily ? 'Este código ya se ha usado todas las veces que se podía.'
                : 'El descuento «'.$this->name.'» ya ha gastado sus usos ('.$this->usesLabel().'). Súbele el máximo en Tarifas y condiciones si quieres dárselo a alguien más.';
        }

        return null;
    }

    /**
     * Se lo pone a un alumno si todavía se puede y devuelve null; si no, devuelve el motivo y no cambia nada.
     * Se bloquea la fila mientras tanto para que dos familias no gasten a la vez el último uso.
     */
    public function assignTo(Student $student, string $source = 'team', ?Carbon $until = null, ?int $baseCents = null): ?string
    {
        return DB::transaction(function () use ($student, $source, $until, $baseCents) {
            $fresh = static::withTrashed()->lockForUpdate()->findOrFail($this->id);
            $sub = $student->subscription()->first();
            if (! $sub) {
                return $student->first_name.' no tiene cuota a la que aplicar un descuento.';
            }
            $student->setRelation('subscription', $sub);
            if ($source !== 'team' && (int) $sub->discount_id === (int) $fresh->id) {
                return $student->first_name.' ya tiene este descuento.';
            }
            if ((int) $sub->discount_id !== (int) $fresh->id && ($why = $fresh->refusalFor($student, $source !== 'team'))) {
                return $why;
            }
            $sub->setDiscount($fresh, $until, $baseCents, $source);
            $this->refresh();

            return null;
        });
    }

    /**
     * Quien se quedó en «Pendiente de pago» no llegó a usarlo: al eliminarlo o darlo de baja, su uso vuelve a estar libre
     * para que el código no se pierda con una inscripción a medias.
     */
    public static function releaseFor(Student $student): void
    {
        $sub = $student->subscription()->first();
        if ($student->status !== 'pending_payment' || ! $sub?->discount_id) {
            return;
        }
        DB::transaction(function () use ($student, $sub) {
            $discount = static::withTrashed()->lockForUpdate()->find($sub->discount_id);
            if ($discount && $discount->uses()->where('student_id', $student->id)->delete()) {
                $discount->forceFill(['times_used' => max(0, (int) $discount->times_used - 1)])->save();
            }
            $sub->setDiscount(null);
        });
    }

    /** Lo que necesita la inscripción para enseñar el descuento en el resumen antes de enviar nada. */
    public function forSummary(): array
    {
        return ['code' => $this->code, 'label' => $this->label(), 'hint' => $this->durationHint(), 'percent' => $this->percent,
            'amount' => $this->percent === null ? (int) $this->amount_cents : null, 'once' => $this->isOnce(), 'left' => $this->usesLeft()];
    }

    /** «todas las cuotas» o «solo el próximo cobro». */
    public function durationHint(): string
    {
        return $this->isOnce() ? 'solo el próximo cobro' : 'todas las cuotas';
    }

    /** Para elegirlo en un desplegable: «Hermanos (−10 %) · todas las cuotas», con lo que le queda si tiene máximo. */
    public function optionLabel(): string
    {
        $left = $this->usesLeft();

        return $this->label().' · '.$this->durationHint().($left === null ? '' : ($left === 0 ? ' · sin usos libres' : ' · '.($left === 1 ? 'queda 1 uso' : 'quedan '.$left.' usos')));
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
