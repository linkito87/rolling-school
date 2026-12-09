<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Una clase en una fecha concreta. */
class ClassSession extends Model
{
    protected $fillable = ['class_group_id', 'date', 'cancelled'];

    protected function casts(): array
    {
        return ['date' => 'date', 'cancelled' => 'boolean'];
    }

    /** Se guarda siempre como Y-m-d para poder buscar por fecha en cualquier base de datos. */
    public function setDateAttribute($value): void
    {
        $this->attributes['date'] = Carbon::parse($value)->toDateString();
    }

    public static function findFor(int $groupId, Carbon|string $date): ?self
    {
        return static::where('class_group_id', $groupId)->where('date', Carbon::parse($date)->toDateString())->first();
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ClassGroup::class, 'class_group_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    public function recoveries(): HasMany
    {
        return $this->hasMany(Absence::class, 'recovery_session_id');
    }

    public function startsAt(): Carbon
    {
        return Carbon::parse($this->date->toDateString().' '.$this->group->starts_at);
    }

    /** Plazas ocupadas: alumnos fijos que no han avisado + recuperaciones + pruebas. */
    public function occupied(): int
    {
        $regular = $this->group->activeStudents()->count() - $this->absences()->count();
        $trials = Student::where('trial_session_id', $this->id)->count();

        return max(0, $regular) + $this->recoveries()->count() + $trials;
    }

    public function freeSpots(): int
    {
        return max(0, $this->group->capacity - $this->occupied());
    }

    public function label(): string
    {
        return DAY_NAMES[$this->date->dayOfWeekIso].' '.fmt_day($this->date).' · '.substr($this->group->starts_at, 0, 5);
    }
}
