<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Services\Calendar;
use App\Services\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Calendario: qué hay cada día, festivos y clases canceladas un día concreto. */
class CalendarController extends Controller
{
    /** Qué hay cada día (semana o mes), con los festivos y las clases canceladas. Las clases se crean en Clases. */
    public function index(Request $request, Schedule $schedule)
    {
        $view = $request->query('vista') === 'mes' ? 'mes' : 'semana';
        $date = rescue(fn () => Carbon::parse((string) $request->query('fecha', today()->toDateString())), today(), false)->startOfDay();
        $modality = $request->query('modalidad') ?: null;

        return view('admin.calendar', [
            'title' => 'Calendario', 'view' => $view, 'date' => $date,
            'week' => $view === 'semana' ? $schedule->week($date, $modality) : null,
            'month' => $view === 'mes' ? $schedule->month($date, $modality) : null,
            'upcomingHolidays' => Holiday::where('ends_on', '>=', today()->toDateString())->orderBy('starts_on')->get(),
            'cancelled' => ClassSession::where('cancelled', true)->whereNull('holiday_id')->where('date', '>=', today()->toDateString())
                ->with('group.level')->orderBy('date')->limit(20)->get(),
            // Para «Cancelar una clase»: las clases activas, por día.
            'groups' => ClassGroup::with('level')->where('active', true)->orderBy('weekday')->orderBy('starts_at')->get(),
        ]);
    }

    public function storeHoliday(Request $request, Calendar $calendar)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'starts_on' => 'required|date|after_or_equal:today',
            'ends_on' => 'nullable|date|after_or_equal:starts_on',
        ], ['starts_on.after_or_equal' => 'El festivo tiene que ser de hoy en adelante.', 'ends_on.after_or_equal' => 'La fecha final no puede ser anterior a la inicial.']);
        $from = Carbon::parse($data['starts_on']);
        $to = Carbon::parse($data['ends_on'] ?? $data['starts_on']);
        if ($from->diffInDays($to) > 200) {
            return back()->withInput()->with('error', 'Un periodo sin clases no puede pasar de 200 días.');
        }
        $holiday = $calendar->addHoliday($data['name'], $from, $to, $request->user());

        $one = $holiday->starts_on->equalTo($holiday->ends_on);

        return back()->with('ok', 'Festivo «'.$holiday->name.'» añadido ('.$holiday->label().'). '.($one ? 'Ese día no hay clase ni se puede reservar.' : 'Esos días no hay clase ni se puede reservar.'));
    }

    public function destroyHoliday(Request $request, Holiday $holiday, Calendar $calendar)
    {
        $calendar->removeHoliday($holiday, $request->user());

        return back()->with('ok', 'Festivo quitado. Las clases de esos días vuelven a estar activas.');
    }

    /** Cancelar una clase concreta desde el calendario (grupo + fecha). */
    public function cancel(Request $request, Calendar $calendar)
    {
        $data = $request->validate([
            'group' => 'required|exists:class_groups,id', 'date' => 'required|date|after_or_equal:today',
            'reason' => 'required|string|min:4|max:250',
        ], ['date.after_or_equal' => 'No se puede cancelar una clase pasada.']);
        $group = ClassGroup::findOrFail($data['group']);
        $date = Carbon::parse($data['date']);
        if ($date->dayOfWeekIso !== (int) $group->weekday) {
            return back()->withInput()->with('error', 'Esa clase es los '.mb_strtolower(DAY_NAMES[$group->weekday]).': el '.fmt_date($date).' no hay.');
        }
        [$ok, $msg] = $calendar->cancelSession($group->sessionOn($date), $data['reason'], $request->user());

        return back()->with($ok ? 'ok' : 'error', $msg);
    }
}
