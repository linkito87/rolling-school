<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attendance extends Model
{
    public $timestamps = false;

    protected $fillable = ['class_session_id', 'student_id', 'kind', 'checked_by', 'checked_at', 'absence_id'];

    public const KINDS = ['regular' => 'Fijo', 'recovery' => 'Recupera', 'trial' => 'Prueba', 'extra' => 'Extra'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ClassSession::class, 'class_session_id');
    }

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }
}
