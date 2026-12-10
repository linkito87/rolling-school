<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentItem extends Model
{
    public $timestamps = false;

    protected $fillable = ['payment_id', 'student_id', 'kind', 'description', 'amount_cents', 'period_start', 'period_end'];

    /** Qué es cada línea de un cobro. La cuota no se quita a mano: sale de la suscripción. */
    public const KINDS = ['enrollment' => 'Matrícula', 'prorata' => 'Primera cuota', 'period' => 'Cuota', 'extra' => 'Extra'];

    /** Se puede quitar de un cobro pendiente (la matrícula y los conceptos añadidos a mano). */
    public function removable(): bool
    {
        return in_array($this->kind, ['enrollment', 'extra'], true);
    }

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
