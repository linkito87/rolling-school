<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\Price;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing;
use App\Services\Proration;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    public function __construct(private Billing $billing) {}

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $students = Student::query()->with('guardian', 'level', 'subscription', 'groups')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhereRaw(full_name_sql().' like ?', [$like])->orWhere('email', 'like', $like)
                    ->orWhereHas('guardian', fn ($g) => $g->where('email', 'like', $like)->orWhere('name', 'like', $like)));
            })
            ->when($request->query('estado'), fn ($x, $v) => $x->where('status', $v))
            ->when($request->query('modalidad'), fn ($x, $v) => $x->where('modality', $v))
            ->when($request->query('nivel'), fn ($x, $v) => $v === 'none' ? $x->whereNull('level_id') : $x->where('level_id', $v))
            ->when($request->query('cuota'), fn ($x, $v) => $x->whereHas('subscription', fn ($s) => $s->where('status', $v)))
            ->orderBy('first_name')->orderBy('last_name')->paginate(50)->withQueryString();

        return view('admin.students.index', ['title' => 'Alumnos', 'students' => $students, 'levels' => Level::ordered()]);
    }

    public function create(Request $request)
    {
        $guardian = $request->query('titular') ? User::find($request->query('titular')) : null;

        return view('admin.students.create', [
            'title' => 'Nuevo alumno', 'guardian' => $guardian, 'prices' => Price::matrix(), 'levels' => Level::ordered(),
            'prorata' => Proration::label(today()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email:filter|max:190',
            'name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:30',
            'tax_id' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:190',
            'self' => 'nullable|boolean',
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:120',
            'birthdate' => 'nullable|date|before:today',
            'modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'weekly' => 'required|integer|in:1,2',
            'period' => ['required', Rule::in(array_keys(config('school.periods')))],
            'level_id' => 'nullable|exists:levels,id',
            'notes' => 'nullable|string|max:2000',
            'enrollment' => 'nullable|boolean',
            'send' => 'nullable|boolean',
        ]);
        if ($request->boolean('self') && ! empty($data['birthdate']) && Carbon::parse($data['birthdate'])->age < config('school.adult_age')) {
            return back()->withInput()->with('error', 'Un menor no puede ser su propio titular: indica los datos del tutor legal.');
        }

        [$student, $payment] = DB::transaction(function () use ($data, $request) {
            $guardian = User::firstOrNew(['email' => User::normalizeEmail($data['email'])]);
            $guardian->fill(array_filter([
                'name' => $guardian->name ?: $data['name'], 'phone' => $data['phone'] ?? null,
                'tax_id' => $data['tax_id'] ?? null, 'address' => $data['address'] ?? null,
            ]))->save();
            $student = Student::create([
                'guardian_id' => $guardian->id, 'is_self' => $request->boolean('self'),
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'birthdate' => $data['birthdate'] ?? null,
                'email' => $request->boolean('self') ? $guardian->email : null, 'modality' => $data['modality'],
                'level_id' => $data['level_id'] ?? null, 'notes' => $data['notes'] ?? null, 'status' => 'pending_payment',
            ]);
            $this->billing->subscribe($student, (int) $data['weekly'], $data['period']);
            $payment = $this->billing->createSignupPayment($guardian, [$student], $request->boolean('enrollment'), Auth::user());

            return [$student, $payment];
        });

        if ($request->boolean('send')) {
            $this->billing->sendPaymentRequest($payment);
        }

        return redirect('/admin/alumnos/'.$student->id)->with('ok', $request->boolean('send')
            ? 'Alumno creado. Hemos enviado a '.$student->guardian->email.' el enlace para añadir la tarjeta y pagar '.money($payment->amount_cents).'.'
            : 'Alumno creado. El cobro inicial de '.money($payment->amount_cents).' queda pendiente.');
    }

    public function show(Student $student)
    {
        $student->load('guardian.students', 'level', 'subscription', 'groups.level', 'trialSession.group.level');
        $payments = $student->guardian->payments()->whereHas('items', fn ($q) => $q->where('student_id', $student->id))->with('items')->get();
        $groups = ClassGroup::where('active', true)->with('level', 'monitor')->orderBy('modality')->orderBy('weekday')->orderBy('starts_at')->get();
        $trialDates = [];
        foreach ($groups as $g) {
            foreach (array_slice($g->datesBetween(today(), today()->addWeeks(4)), 0, 4) as $d) {
                $trialDates[] = ['group' => $g, 'date' => $d];
            }
        }
        usort($trialDates, fn ($a, $b) => [$a['date']->timestamp, $a['group']->starts_at] <=> [$b['date']->timestamp, $b['group']->starts_at]);

        return view('admin.students.show', [
            'title' => $student->fullName(), 'student' => $student, 'payments' => $payments,
            'groups' => $groups, 'trialDates' => $trialDates, 'levels' => Level::ordered(), 'prices' => Price::matrix(),
            'attendances' => $student->attendances()->with('session.group')->limit(30)->get(),
            'absences' => $student->absences()->with('session.group', 'recoverySession.group')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:120',
            'birthdate' => 'nullable|date|before:today', 'email' => 'nullable|email:filter|max:190', 'phone' => 'nullable|string|max:30',
            'modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'level_id' => 'nullable|exists:levels,id', 'notes' => 'nullable|string|max:2000', 'health_notes' => 'nullable|string|max:500',
        ]);
        $student->update($data + ['image_consent' => $request->boolean('image_consent')]);

        return back()->with('ok', 'Datos del alumno guardados.');
    }

    /** Asigna (o quita) la clase de prueba. */
    public function trial(Request $request, Student $student)
    {
        if (! $request->filled('slot')) {
            $student->update(['trial_session_id' => null]);

            return back()->with('ok', 'Clase de prueba quitada.');
        }
        [$groupId, $date] = explode('|', (string) $request->input('slot')) + [null, null];
        $group = ClassGroup::findOrFail((int) $groupId);
        $session = $group->sessionOn((string) $date);
        $student->update(['trial_session_id' => $session->id]);
        if ($request->boolean('notify')) {
            $this->billing->notify($student->guardian, 'Tu clase de prueba', [
                'Hemos reservado la clase de prueba de '.$student->first_name.':',
                DAY_NAMES[$session->date->dayOfWeekIso].' '.fmt_date($session->date).' a las '.substr($group->starts_at, 0, 5).' · '.modality_label($group->modality).($group->location ? ' · '.$group->location : '').'.',
                'Después de la clase te diremos su nivel y su grupo definitivo.',
            ], url('/app'), 'Ver en mi app');
        }

        return back()->with('ok', 'Clase de prueba asignada: '.$session->label().'.');
    }

    /** Asigna nivel y grupos fijos: el alumno pasa a activo. */
    public function groups(Request $request, Student $student)
    {
        $data = $request->validate(['level_id' => 'nullable|exists:levels,id', 'groups' => 'array', 'groups.*' => 'integer|exists:class_groups,id']);
        $ids = array_values(array_unique($data['groups'] ?? []));
        $weekly = $student->subscription?->weekly ?? 1;
        if (count($ids) > $weekly) {
            return back()->with('error', 'Su tarifa es de '.$weekly.' '.($weekly == 1 ? 'clase' : 'clases').' a la semana: elige como máximo '.$weekly.'.');
        }
        $sync = [];
        foreach ($ids as $id) {
            $sync[$id] = ['since' => $student->groups->firstWhere('id', $id)?->pivot->since ?? today()->toDateString()];
        }
        $student->groups()->sync($sync);
        $student->level_id = $data['level_id'] ?? $student->level_id;
        if ($ids && in_array($student->status, ['trial', 'pending_payment'], true) && $student->subscription?->status === 'active') {
            $student->status = 'active';
        }
        $student->save();
        if ($ids && $request->boolean('notify')) {
            $student->load('groups.level');
            $this->billing->notify($student->guardian, 'Ya tienes clase asignada', array_merge(
                [$student->first_name.' ya tiene nivel'.($student->level ? ' ('.$student->level->name.')' : '').' y estas son sus clases:'],
                $student->groups->map(fn ($g) => '• '.$g->label().($g->location ? ' · '.$g->location : ''))->all(),
                ['Si algún día no podéis venir, avisad desde la app y podréis recuperar la clase.'],
            ), url('/app/clases'), 'Ver mis clases');
        }

        return back()->with('ok', $ids ? 'Grupos guardados.' : 'El alumno ya no tiene grupos asignados.');
    }

    public function subscription(Request $request, Student $student)
    {
        $sub = $student->subscription;
        abort_unless($sub, 404);
        $data = $request->validate([
            'weekly' => 'required|integer|in:1,2', 'period' => ['required', Rule::in(array_keys(config('school.periods')))],
            'amount' => 'nullable|numeric|min:0|max:10000', 'status' => ['required', Rule::in(array_keys(Subscription::STATUSES))],
            'next_charge_on' => 'nullable|date', 'ends_on' => 'nullable|date',
        ]);
        $planChanged = $data['weekly'] != $sub->weekly || $data['period'] !== $sub->period;
        $price = Price::for($student->modality, (int) $data['weekly'], $data['period']);
        $amount = ($data['amount'] ?? '') !== '' && ! $planChanged ? (int) round($data['amount'] * 100) : ($price?->amount_cents ?? $sub->amount_cents);
        $sub->update([
            'weekly' => $data['weekly'], 'period' => $data['period'], 'amount_cents' => $amount, 'status' => $data['status'],
            'next_charge_on' => $data['next_charge_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
        ]);

        return back()->with('ok', 'Suscripción actualizada.');
    }

    public function cancel(Request $request, Student $student)
    {
        if ($request->input('when') === 'end' && $student->subscription?->current_period_end) {
            $student->subscription->update(['ends_on' => $student->subscription->current_period_end, 'next_charge_on' => null]);

            return back()->with('ok', 'Baja programada para el '.fmt_date($student->subscription->current_period_end).'. No se cobrarán más cuotas.');
        }
        $this->billing->cancel($student);

        return back()->with('ok', 'Alumno dado de baja.');
    }

    public function reactivate(Student $student)
    {
        $sub = $student->subscription;
        $student->update(['status' => $student->groups()->exists() ? 'active' : 'trial']);
        $sub?->update(['status' => 'active', 'ends_on' => null, 'next_charge_on' => $sub->next_charge_on ?? $this->billing->chargeDateAfter(today()->endOfMonth())]);

        return back()->with('ok', 'Alumno reactivado. Próximo cobro: '.fmt_date($sub?->refresh()->next_charge_on).'.');
    }
}
