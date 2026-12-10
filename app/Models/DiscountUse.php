<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un alumno que ha usado un descuento, y cómo le llegó: lo puso el equipo, lo escribió en la inscripción o en la app. */
class DiscountUse extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['discount_id', 'student_id', 'source'];

    public const SOURCES = ['team' => 'Lo puso el equipo', 'signup' => 'En la inscripción', 'app' => 'Desde la app'];

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class)->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
