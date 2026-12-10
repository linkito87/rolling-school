<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/** Días sin clase (festivos, vacaciones). Pueden ser un día o un rango. */
class Holiday extends Model
{
    use SoftDeletes;

    protected $fillable = ['starts_on', 'ends_on', 'name'];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function setStartsOnAttribute($v): void
    {
        $this->attributes['starts_on'] = Carbon::parse($v)->toDateString();
    }

    public function setEndsOnAttribute($v): void
    {
        $this->attributes['ends_on'] = Carbon::parse($v)->toDateString();
    }

    /** Festivo que cae en esa fecha, si lo hay. */
    public static function onDate(Carbon|string $date): ?self
    {
        $d = Carbon::parse($date)->toDateString();
        if (! array_key_exists($d, self::$cache)) {
            self::$cache[$d] = static::where('starts_on', '<=', $d)->where('ends_on', '>=', $d)->first();
        }

        return self::$cache[$d];
    }

    /** @var array<string, ?self> */
    private static array $cache = [];

    public static function flush(): void
    {
        self::$cache = [];
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    public function label(): string
    {
        return $this->starts_on->equalTo($this->ends_on) ? fmt_date($this->starts_on) : fmt_date($this->starts_on).' – '.fmt_date($this->ends_on);
    }
}
