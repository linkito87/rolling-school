<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/** Clase semanal: un día, una hora, una modalidad y un nivel. */
class ClassGroup extends Model
{
    use SoftDeletes;

    protected $fillable = ['modality', 'level_id', 'weekday', 'starts_at', 'ends_at', 'capacity', 'monitor_id', 'location', 'active', 'inactive_reason'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(Level::class)->withTrashed();
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'monitor_id');
    }

    public function students(): BelongsToMany
    {
        return $this->belongsToMany(Student::class)->withPivot('since');
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(ClassSession::class);
    }

    public function waitlist(): HasMany
    {
        return $this->hasMany(WaitlistEntry::class)->orderBy('created_at');
    }

    public function activeStudents(): BelongsToMany
    {
        return $this->students()->where('status', 'active');
    }

    public function time(): string
    {
        return substr($this->starts_at, 0, 5).'–'.substr($this->ends_at, 0, 5);
    }

    public function label(bool $withDay = true): string
    {
        return ($withDay ? DAY_NAMES[$this->weekday].' ' : '').substr($this->starts_at, 0, 5)
            .' · '.modality_label($this->modality).' · '.($this->level?->name ?? 'Todos los niveles');
    }

    /** Sesión (clase concreta) de una fecha: se crea al necesitarla. */
    public function sessionOn(Carbon|string $date): ClassSession
    {
        $date = Carbon::parse($date)->toDateString();

        $session = ClassSession::firstOrCreate(['class_group_id' => $this->id, 'date' => $date]);
        if ($session->wasRecentlyCreated && ($holiday = Holiday::onDate($date))) {
            $session->update(['cancelled' => true, 'cancel_reason' => $holiday->name, 'cancelled_at' => now(), 'holiday_id' => $holiday->id]);
        }

        return $session;
    }

    /** Próximas fechas de esta clase desde $from (incluido) hasta $to. @return Carbon[] */
    public function datesBetween(Carbon $from, Carbon $to): array
    {
        $d = $from->copy()->startOfDay();
        while ($d->dayOfWeekIso !== (int) $this->weekday) {
            $d->addDay();
        }
        $out = [];
        for (; $d->lte($to); $d->addWeek()) {
            $out[] = $d->copy();
        }

        return $out;
    }
}
