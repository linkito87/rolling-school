<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\Discount;
use App\Models\Level;
use App\Models\Price;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\Terms;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function index()
    {
        $terms = Terms::current();

        return view('admin.settings', [
            'title' => 'Tarifas y condiciones', 'prices' => Price::matrix(), 'levels' => Level::ordered(), 'terms' => $terms,
            'discounts' => Discount::withCount(['subscriptions' => fn ($q) => $q->where('status', '!=', 'cancelled')])->orderBy('name')->get(),
            'levelStudents' => Student::where('status', '!=', 'cancelled')->selectRaw('level_id, count(*) as n')->groupBy('level_id')->pluck('n', 'level_id'),
            'levelGroups' => ClassGroup::selectRaw('level_id, count(*) as n')->groupBy('level_id')->pluck('n', 'level_id'),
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

    /** Crea un tipo de descuento o lo edita mientras nadie lo haya usado: después ya no se toca (se crea otro). */
    public function saveDiscount(Request $request, ?Discount $discount = null)
    {
        if ($discount?->isUsed()) {
            return back()->with('error', 'El descuento «'.$discount->name.'» ya se ha usado y no se puede editar. Crea uno nuevo y, si quieres, elimina este.');
        }
        $data = $request->validate([
            'name' => 'required|string|max:60', 'type' => 'required|in:percent,amount', 'value' => 'required|numeric|min:0.01|max:1000',
            'duration' => ['required', Rule::in(array_keys(Discount::DURATIONS))],
        ], ['name.required' => 'Ponle un nombre al descuento.', 'value.required' => 'Indica cuánto se descuenta.', 'duration.required' => 'Elige si es recurrente o de una sola vez.']);
        if ($data['type'] === 'percent' && $data['value'] > 100) {
            return back()->with('error', 'Un porcentaje no puede pasar de 100.');
        }
        $attrs = ['name' => trim($data['name']), 'percent' => $data['type'] === 'percent' ? (int) round($data['value']) : null,
            'amount_cents' => $data['type'] === 'amount' ? (int) round($data['value'] * 100) : null, 'duration' => $data['duration']];
        $discount ? $discount->update($attrs) : $discount = Discount::create($attrs);

        return back()->with('ok', 'Descuento «'.$discount->label().'» guardado: se aplica a '.$discount->durationHint().'. Elígelo al dar de alta, en la ficha de un alumno o marcando varios en Alumnos.');
    }

    /** Elimina el tipo de descuento. Quienes lo tienen ahora lo conservan o lo pierden, según se elija. */
    public function destroyDiscount(Request $request, Discount $discount)
    {
        $subs = $discount->subscriptions()->where('status', '!=', 'cancelled')->whereHas('student')->with('student')->get();
        $strip = $request->input('holders') === 'quitar';
        if ($subs->isNotEmpty() && ! in_array($request->input('holders'), ['quitar', 'mantener'], true)) {
            return back()->with('error', 'Elige qué pasa con los alumnos que tienen ahora este descuento.');
        }
        if ($strip) {
            foreach ($subs as $sub) {
                $sub->setDiscount(null);
                Audit::student($sub->student, 'student.discount', 'Quitado al eliminar «'.$discount->name.'»: vuelve a '.money($sub->amount_cents));
            }
        }
        $discount->delete();
        Audit::log('discount.remove', $discount->label(), $subs->isEmpty() ? null : ($strip ? 'Quitado a '.$subs->count() : 'Lo conservan '.$subs->count()));
        $n = $subs->count();

        return back()->with('ok', 'Descuento «'.$discount->name.'» eliminado (está en la Papelera). '.($n === 0 ? 'Nadie lo tenía.'
            : ($strip ? ($n === 1 ? 'Se le ha quitado al alumno que lo tenía: su cuota vuelve' : 'Se les ha quitado a los '.$n.' alumnos que lo tenían: su cuota vuelve').' a la tarifa desde el próximo cobro.'
                : ($n === 1 ? 'El alumno que lo tiene lo conserva' : 'Los '.$n.' alumnos que lo tienen lo conservan').' hasta que se lo quites en su ficha.')).' No se ha enviado ningún email.');
    }
}
