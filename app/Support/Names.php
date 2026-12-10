<?php

namespace App\Support;

/** Nombres propios bien escritos: «ANA DE LA FUENTE» → «Ana de la Fuente». */
class Names
{
    private const PARTICLES = ['de', 'del', 'la', 'las', 'los', 'y', 'e', 'da', 'do', 'dos', 'das', 'van', 'von', 'di', 'i'];

    /**
     * Devuelve el nombre corregido, o el mismo si no hay nada que tocar. Solo cambia las mayúsculas cuando
     * todo está en mayúsculas o todo en minúsculas: un nombre con mezcla se supone escrito a propósito.
     * $surname: es un apellido, que se lee detrás del nombre.
     */
    public static function tidy(?string $name, bool $surname = false): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', (string) $name));
        if ($clean === '' || ! preg_match('/\p{L}{2}/u', $clean)) {
            return $clean;
        }
        $allUpper = mb_strtoupper($clean) === $clean;
        $allLower = mb_strtolower($clean) === $clean;
        if (! $allUpper && ! $allLower) {
            return $clean;
        }
        $words = explode(' ', mb_strtolower($clean));
        foreach ($words as $i => $w) {
            // En un apellido, la partícula inicial también va en minúscula: «Ana de la Fuente».
            if (($i > 0 || $surname) && in_array($w, self::PARTICLES, true) && count($words) > 1) {
                continue;
            }
            // Cada parte de un nombre compuesto con guion o apóstrofo empieza en mayúscula.
            $words[$i] = preg_replace_callback('/(^|[-\'’])(\p{L})/u', fn ($m) => $m[1].mb_strtoupper($m[2]), $w);
        }

        return implode(' ', $words);
    }

    public static function needsTidy(?string $name, bool $surname = false): bool
    {
        return (string) $name !== '' && static::tidy($name, $surname) !== (string) $name;
    }
}
