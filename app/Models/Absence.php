<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Clase que el alumno avisa que no hará. Le da derecho a recuperarla en otra clase hasta recover_until. */
class Absence extends Model
{
    protected $fillable = ['student_id', 'class_session_id', 'recover_until', 'recovery_session_id', 'by_school'];

    protected function casts(): array
    {
        return ['recover_until' => 'date'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function recoverySession(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'recovery_session_id');
    }

    public function isOpen(): bool
    {
        return ! $this->recovery_session_id && ! $this->recover_until->isBefore(today());
    }
}
