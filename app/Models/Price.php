<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Price extends Model
{
    protected $fillable = ['modality', 'weekly', 'period', 'amount_cents'];

    public static function for(string $modality, int $weekly, string $period): ?self
    {
        return static::where(compact('modality', 'weekly', 'period'))->first();
    }

    /** [modality][weekly][period] => céntimos, para el formulario de inscripción. */
    public static function matrix(): array
    {
        $out = [];
        foreach (static::all() as $p) {
            $out[$p->modality][$p->weekly][$p->period] = $p->amount_cents;
        }

        return $out;
    }

    public function months(): int
    {
        return config('school.periods')[$this->period] ?? 1;
    }
}
