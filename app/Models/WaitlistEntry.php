<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Alguien que espera plaza en una clase: un alumno de la escuela o una persona que aún no lo es. */
class WaitlistEntry extends Model
{
    use SoftDeletes;

    protected $fillable = ['class_group_id', 'student_id', 'name', 'phone', 'email', 'note', 'notified_at', 'created_by'];

    protected function casts(): array
    {
        return ['notified_at' => 'datetime'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id')->withTrashed();
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function displayName(): string
    {
        return $this->student?->fullName() ?? $this->name;
    }

    /** Email al que avisar: el de la cuenta si es alumno, o el que nos dejó. */
    public function contactEmail(): ?string
    {
        return $this->student?->guardian?->email ?? ($this->email ?: null);
    }

    public function contactPhone(): ?string
    {
        return $this->student ? ($this->student->guardian?->phone ?: $this->phone) : ($this->phone ?: null);
    }
}
