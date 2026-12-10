<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\Names;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Revisión de datos: lo que quedó a medias al importar o al dar de alta deprisa. Nada se cambia solo. */
class DataReviewController extends Controller
{
    private const CACHE = 'review.pending';

    /** Campos de nombre de un alumno y si cada uno es un apellido. */
    private const STUDENT_FIELDS = ['first_name' => false, 'last_name' => true, 'contact_first_name' => false, 'contact_last_name' => true];

    /** Alumnos (no eliminados) con algún nombre todo en mayúsculas o todo en minúsculas. */
    public static function untidyStudents(): Collection
    {
        return Student::with('guardian')->orderBy('first_name')->get()->filter(function (Student $s) {
            foreach (self::STUDENT_FIELDS as $f => $surname) {
                if (Names::needsTidy($s->$f, $surname)) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    public static function untidyAccounts(): Collection
    {
        return User::where('role', 'member')->whereNotNull('name')->orderBy('name')->get()->filter(fn (User $u) => Names::needsTidy($u->name))->values();
    }

    /** Cuántas cosas hay por revisar (para el aviso del Resumen). */
    public static function pending(): int
    {
        // Se consulta en cada página del panel (aviso del menú): se guarda unos minutos.
        return (int) Cache::remember(self::CACHE, 300, fn () => static::untidyStudents()->count() + static::untidyAccounts()->count()
            + Student::where('status', '!=', 'cancelled')->whereNull('birthdate')->count() + static::staleLevels()->count());
    }

    /** Clases y alumnos que siguen apuntando a un nivel eliminado. */
    public static function staleLevels(): Collection
    {
        $gone = Level::onlyTrashed()->get()->keyBy('id');
        if ($gone->isEmpty()) {
            return collect();
        }
        $groups = ClassGroup::whereIn('level_id', $gone->keys())->get()->map(fn (ClassGroup $g) => [
            'what' => 'Clase', 'name' => DAY_NAMES[$g->weekday].' '.substr($g->starts_at, 0, 5).' · '.modality_label($g->modality),
            'level' => $gone[$g->level_id], 'href' => '/admin/clases/'.$g->id.'?tab=datos',
        ]);
        $students = Student::whereIn('level_id', $gone->keys())->where('status', '!=', 'cancelled')->get()->map(fn (Student $s) => [
            'what' => 'Alumno', 'name' => $s->fullName(), 'level' => $gone[$s->level_id], 'href' => '/admin/alumnos/'.$s->id.'?tab=clases',
        ]);

        return $groups->concat($students)->values();
    }

    public function index()
    {
        $students = static::untidyStudents();
        $accounts = static::untidyAccounts();
        $names = $students->map(fn (Student $s) => [
            'key' => 's'.$s->id, 'what' => 'Alumno', 'href' => '/admin/alumnos/'.$s->id.'?tab=datos',
            'now' => trim($s->first_name.' '.$s->last_name).($s->contact_first_name || $s->contact_last_name ? ' · contacto: '.trim($s->contact_first_name.' '.$s->contact_last_name) : ''),
            'new' => trim(Names::tidy($s->first_name).' '.Names::tidy($s->last_name, true))
                .($s->contact_first_name || $s->contact_last_name ? ' · contacto: '.trim(Names::tidy($s->contact_first_name).' '.Names::tidy($s->contact_last_name, true)) : ''),
        ])->concat($accounts->map(fn (User $u) => [
            'key' => 'u'.$u->id, 'what' => 'Cuenta', 'href' => '/admin/titulares/'.$u->id, 'now' => $u->name, 'new' => Names::tidy($u->name),
        ]));

        // Posibles duplicados: mismo nombre y apellidos (sin mayúsculas ni acentos) entre alumnos no eliminados.
        $norm = fn (Student $s) => preg_replace('/\s+/', ' ', trim(Str::ascii(mb_strtolower($s->first_name.' '.$s->last_name))));
        $dupes = Student::with('guardian')->get()->groupBy($norm)->filter(fn ($g, $k) => $k !== '' && $g->count() > 1)->values();

        Cache::forget(self::CACHE);

        return view('admin.students.review', [
            'title' => 'Revisar datos', 'names' => $names,
            'noBirth' => Student::where('status', '!=', 'cancelled')->whereNull('birthdate')->with('guardian')->orderBy('first_name')->get(),
            'noLevel' => Student::where('status', 'active')->whereNull('level_id')->count(),
            'stale' => static::staleLevels(), 'dupes' => $dupes,
        ]);
    }

    /** Corrige las mayúsculas de los nombres marcados. */
    public function names(Request $request)
    {
        $data = $request->validate(['ids' => 'required|array|min:1', 'ids.*' => ['string', 'regex:/^[su]\d+$/']], ['ids.required' => 'Marca al menos un nombre.']);
        $done = 0;
        foreach ($data['ids'] as $key) {
            $id = (int) substr($key, 1);
            if ($key[0] === 's' && ($s = Student::find($id))) {
                $before = $s->fullName();
                $new = [];
                foreach (self::STUDENT_FIELDS as $f => $surname) {
                    $new[$f] = $s->$f !== null ? Names::tidy($s->$f, $surname) : null;
                }
                $s->fill($new);
                if ($s->isDirty()) {
                    $s->save();
                    Audit::student($s, 'student.rename', $before.' → '.$s->fullName());
                    $done++;
                }
            } elseif ($key[0] === 'u' && ($u = User::where('role', 'member')->find($id)) && Names::needsTidy($u->name)) {
                $before = $u->name;
                $u->update(['name' => Names::tidy($u->name)]);
                Audit::log('account.rename', $u->email, $before.' → '.$u->name);
                $done++;
            }
        }

        Cache::forget(self::CACHE);

        return back()->with('ok', $done.' '.($done === 1 ? 'nombre corregido' : 'nombres corregidos').'. No se ha enviado ningún email.');
    }

    /** Guarda las fechas de nacimiento que se han rellenado. */
    public function births(Request $request)
    {
        $data = $request->validate(['birth' => 'array', 'birth.*' => 'nullable|date|before:today|after:1920-01-01'],
            ['birth.*.before' => 'Una fecha de nacimiento no puede ser futura.', 'birth.*.after' => 'Revisa el año de alguna fecha.']);
        $done = 0;
        foreach (array_filter($data['birth'] ?? []) as $id => $date) {
            if ($s = Student::whereNull('birthdate')->find((int) $id)) {
                $s->update(['birthdate' => $date]);
                Audit::student($s, 'student.birthdate', fmt_date($s->birthdate));
                $done++;
            }
        }

        Cache::forget(self::CACHE);

        return back()->with($done ? 'ok' : 'error', $done ? $done.' '.($done === 1 ? 'fecha guardada' : 'fechas guardadas').'.' : 'No has rellenado ninguna fecha.');
    }
}
