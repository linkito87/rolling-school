<?php

use Carbon\CarbonInterface;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

const DAY_NAMES = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];
const DAY_SHORT = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];
const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

function fmt_date(?CarbonInterface $date, bool $withTime = false): string
{
    if (! $date) {
        return '—';
    }
    $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $s = $date->format('j').' '.$months[$date->month - 1].' '.$date->format('Y');

    return $withTime ? $s.' · '.$date->format('H:i') : $s;
}

/** "14 dic" */
function fmt_day(?CarbonInterface $date): string
{
    if (! $date) {
        return '—';
    }
    $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    return $date->format('j').' '.$months[$date->month - 1];
}

/** "diciembre 2026" */
function fmt_month(CarbonInterface $date): string
{
    return MONTHS[$date->month - 1].' '.$date->year;
}

function money(int $cents): string
{
    $s = number_format($cents / 100, 2, ',', '.');

    return (str_ends_with($s, ',00') ? substr($s, 0, -3) : $s).' €';
}

function modality_label(?string $m): string
{
    return config('school.modalities')[$m] ?? (string) $m;
}

function period_label(?string $p): string
{
    return config('school.period_labels')[$p] ?? (string) $p;
}

/** Solo permite redirecciones internas. */
function safe_next(?string $next, string $default = '/app'): string
{
    if (is_string($next) && preg_match('#^/[A-Za-z0-9/_\-?=&%.+,:@~]*$#', $next) && ! str_starts_with($next, '//')) {
        return $next;
    }

    return $default;
}

/**
 * Página de paso tras entrar (login o contraseña de acceso): responde 200 con las cookies nuevas y
 * lleva sola al destino. Una redirección con cookies recién puestas se pierde en algunos móviles.
 */
function go_to(string $url, string $title = 'Entrando…'): Response
{
    return response()->view('go', ['url' => $url, 'title' => $title])
        ->header('Cache-Control', 'no-store')
        ->header('X-Robots-Tag', 'noindex, nofollow');
}

/** Asset estático con versión para invalidar caché. */
function rd_asset(string $path): string
{
    $file = public_path('assets/'.$path);

    return '/assets/'.$path.'?v='.(is_file($file) ? substr((string) filemtime($file), -6) : '1');
}

function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name)) ?: [''];

    return mb_strtoupper(mb_substr($parts[0], 0, 1).(isset($parts[1]) ? mb_substr($parts[1], 0, 1) : ''));
}

/** Expresión SQL "nombre apellidos" (SQLite en tests, MySQL en producción). */
function full_name_sql(): string
{
    return DB::getDriverName() === 'sqlite' ? "(first_name || ' ' || last_name)" : "CONCAT(first_name, ' ', last_name)";
}

/** Color de «rueda» de cada alumno de una cuenta, por su posición: para distinguirlos de un vistazo en la app. */
function wheel_class(int $index): string
{
    return 'w-'.['amber', 'blue', 'coral', 'green', 'violet'][$index % 5];
}
