<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Level;
use App\Models\Price;
use App\Models\User;
use App\Support\Audit;
use App\Support\Terms;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $terms = Terms::current();

        return view('admin.settings', [
            'title' => 'Tarifas y condiciones', 'prices' => Price::matrix(), 'levels' => Level::ordered(), 'terms' => $terms,
            'termsPending' => $terms ? User::whereHas('students', fn ($q) => $q->where('status', '!=', 'cancelled'))
                ->where(fn ($q) => $q->whereNull('terms_version')->orWhere('terms_version', '!=', $terms['version']))->count() : null,
        ]);
    }

    public function terms(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:pdf|max:10240', 'reaccept' => 'nullable|boolean'], [
            'file.required' => 'Elige el PDF de las condiciones.', 'file.mimes' => 'Tiene que ser un PDF.', 'file.max' => 'El PDF no puede pasar de 10 MB.',
        ]);
        $first = Terms::current() === null;
        Terms::upload($request->file('file'), $request->boolean('reaccept'), $request->user());

        return back()->with('ok', $first || $request->boolean('reaccept')
            ? 'Condiciones subidas. Las familias tendrán que aceptarlas al pagar o al entrar en la app.'
            : 'PDF de condiciones cambiado. No se pide volver a aceptarlas.');
    }

    /** Las tarifas nuevas se aplican a las altas nuevas; las suscripciones existentes mantienen su importe. */
    public function prices(Request $request)
    {
        foreach ((array) $request->input('price') as $modality => $byWeekly) {
            if (! isset(config('school.modalities')[$modality])) {
                continue;
            }
            foreach ((array) $byWeekly as $weekly => $byPeriod) {
                foreach ((array) $byPeriod as $period => $euros) {
                    if (! in_array((int) $weekly, [1, 2], true) || ! isset(config('school.periods')[$period]) || ! is_numeric(str_replace(',', '.', (string) $euros))) {
                        continue;
                    }
                    Price::updateOrCreate(['modality' => $modality, 'weekly' => (int) $weekly, 'period' => $period],
                        ['amount_cents' => (int) round((float) str_replace(',', '.', (string) $euros) * 100)]);
                }
            }
        }

        return back()->with('ok', 'Tarifas guardadas. Se aplican a las nuevas inscripciones.');
    }

    public function levels(Request $request)
    {
        foreach ((array) $request->input('levels') as $id => $row) {
            $level = Level::find($id);
            if (! $level) {
                continue;
            }
            $level->update(['name' => mb_substr(trim((string) ($row['name'] ?? $level->name)), 0, 60) ?: $level->name, 'position' => (int) ($row['position'] ?? 0)]);
        }
        if ($name = trim((string) $request->input('new'))) {
            Level::create(['name' => mb_substr($name, 0, 60), 'position' => (int) Level::max('position') + 1]);
        }

        return back()->with('ok', 'Niveles guardados.');
    }

    public function destroyLevel(Level $level)
    {
        $level->delete();
        Audit::log('level.remove', $level->name);

        return back()->with('ok', 'Nivel «'.$level->name.'» eliminado.');
    }
}
