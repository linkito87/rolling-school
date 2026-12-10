<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Price;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing;
use App\Services\Broadcaster;
use App\Services\Enrollment;
use App\Services\Proration;
use App\Services\Timeline;
use App\Support\Audit;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController extends Controller
{
    /** Datos personales y persona de contacto (alta y ficha). */
    public const MORE_RULES = [
        'gender' => 'nullable|in:femenino,masculino,otro', 'enrolled_on' => 'nullable|date',
        'document_type' => 'nullable|in:dni,nie,pasaporte,otro', 'document_number' => 'nullable|string|max:30',
        'contact_first_name' => 'nullable|string|max:80', 'contact_last_name' => 'nullable|string|max:120', 'contact_phone' => 'nullable|string|max:30',
    ];

    public static function more(array $data): array
    {
        $out = [];
        foreach (array_keys(self::MORE_RULES) as $k) {
            $out[$k] = isset($data[$k]) && $data[$k] !== '' ? $data[$k] : null;
        }
        $out['document_number'] = $out['document_number'] ? mb_strtoupper(str_replace([' ', '-'], '', $out['document_number'])) : null;

        return $out;
    }

    public function __construct(private Billing $billing) {}

    /** Columnas por las que se puede ordenar el listado. */
    public const SORTS = ['nombre', 'alta', 'cuota', 'estado'];

    /** Filtros de un clic, con su recuento. */
    public static function quick(): array
    {
        $live = fn () => Student::query()->where('status', '!=', 'cancelled');

        return [
            ['Todos', [], Student::count()],
            ['Sin clase fija', ['estado' => 'active', 'grupo' => 'none'], Student::where('status', 'active')->whereDoesntHave('groups')->count()],
            ['Prueba por asignar', ['estado' => 'trial'], Student::where('status', 'trial')->count()],
            ['Pendientes de pago', ['estado' => 'pending_payment'], Student::where('status', 'pending_payment')->count()],
            ['Impagados', ['cuota' => 'past_due'], $live()->whereHas('subscription', fn ($q) => $q->where('status', 'past_due'))->count()],
            ['Sin tarjeta', ['estado' => 'active', 'tarjeta' => 'no'], Student::where('status', 'active')->whereHas('guardian', fn ($g) => $g->whereNull('stripe_pm_id'))->count()],
            ['Sin fecha de nacimiento', ['nacimiento' => 'no'], $live()->whereNull('birthdate')->count()],
            ['De baja', ['estado' => 'cancelled'], Student::where('status', 'cancelled')->count()],
        ];
    }

    public function index(Request $request)
    {
        $query = $this->filtered($request->query());
        if ($request->query('export') === 'xlsx') {
            return $this->export($query, $request->query('de') === 'titulares');
        }
        $sort = in_array($request->query('orden'), self::SORTS, true) ? $request->query('orden') : 'nombre';
        $dir = $request->query('dir') === 'desc' ? 'desc' : 'asc';
        match ($sort) {
            'alta' => $query->orderByRaw('coalesce(enrolled_on, created_at) '.$dir),
            'estado' => $query->orderBy('status', $dir)->orderBy('first_name'),
            'cuota' => $query->orderBy(Subscription::select('amount_cents')->whereColumn('student_id', 'students.id')->limit(1), $dir),
            default => $query->orderBy('first_name', $dir)->orderBy('last_name', $dir),
        };
        $students = $query->paginate(50)->withQueryString();

        return view('admin.students.index', [
            'title' => 'Alumnos', 'students' => $students, 'levels' => Level::ordered(), 'sort' => $sort, 'dir' => $dir,
            'tags' => Student::whereNotNull('tags')->pluck('tags')->flatten()->unique()->sort()->values(),
            'groups' => ClassGroup::where('active', true)->with('level')->withCount('activeStudents')->orderBy('weekday')->orderBy('starts_at')->get(),
            'quick' => self::quick(),
        ]);
    }

    /** Acciones sobre varios alumnos a la vez: los marcados o todos los del filtro. */
    public function bulk(Request $request, Enrollment $enrollment, Broadcaster $broadcaster)
    {
        $data = $request->validate([
            'action' => 'required|in:clase,etiqueta,tarjeta,aviso', 'ids' => 'array', 'ids.*' => 'integer', 'todos' => 'nullable|boolean',
            'filtro' => 'nullable|string|max:2000', 'group_id' => 'nullable|integer|exists:class_groups,id', 'level_id' => 'nullable|integer|exists:levels,id',
            'tag' => 'nullable|string|max:40', 'tag_mode' => 'nullable|in:add,remove',
        ]);
        if ($request->boolean('todos')) {
            parse_str((string) ($data['filtro'] ?? ''), $filter);
            $students = $this->filtered($filter)->get();
        } else {
            $students = Student::with('guardian', 'subscription', 'groups')->whereKey($data['ids'] ?? [])->get();
        }
        if ($students->isEmpty()) {
            return back()->with('error', 'Marca antes algún alumno.');
        }
        $n = $students->count();
        $who = $n.' '.($n === 1 ? 'alumno' : 'alumnos');

        switch ($data['action']) {
            case 'clase':
                $group = isset($data['group_id']) ? ClassGroup::find($data['group_id']) : null;
                if (! $group && empty($data['level_id'])) {
                    return back()->with('error', 'Elige una clase, un nivel o las dos cosas.');
                }
                $done = 0;
                $skipped = [];
                foreach ($students as $s) {
                    if (! empty($data['level_id']) && (int) $s->level_id !== (int) $data['level_id']) {
                        $s->update(['level_id' => $data['level_id']]);
                    }
                    if ($group) {
                        [$ok, $why] = $enrollment->add($s, $group);
                        $ok ? $done++ : $skipped[] = $s->fullName().' ('.$why.')';
                    }
                }
                Audit::log('student.bulk', $who, ($group ? 'Clase: '.$group->label() : '').(! empty($data['level_id']) ? ' · Nivel: '.Level::find($data['level_id'])?->name : ''));
                $msg = $group ? $done.' '.($done === 1 ? 'alumno añadido' : 'alumnos añadidos').' a '.$group->label().'.' : 'Nivel cambiado a '.$who.'.';
                if ($skipped) {
                    $msg .= ' Sin cambios: '.implode(', ', array_slice($skipped, 0, 8)).(count($skipped) > 8 ? ' y '.(count($skipped) - 8).' más' : '').'.';
                }

                return back()->with('ok', $msg.' No se ha enviado ningún email.');

            case 'etiqueta':
                $tag = trim((string) ($data['tag'] ?? ''));
                if ($tag === '') {
                    return back()->with('error', 'Escribe la etiqueta.');
                }
                $remove = ($data['tag_mode'] ?? 'add') === 'remove';
                foreach ($students as $s) {
                    $tags = array_values(array_filter($s->tags ?? [], fn ($t) => mb_strtolower($t) !== mb_strtolower($tag)));
                    if (! $remove) {
                        $tags[] = $tag;
                    }
                    $s->update(['tags' => $tags ?: null]);
                }
                Audit::log('student.bulk', $who, ($remove ? 'Quita la etiqueta ' : 'Etiqueta ').$tag);

                return back()->with('ok', 'Etiqueta «'.$tag.'» '.($remove ? 'quitada a ' : 'puesta a ').$who.'.');

            case 'tarjeta':
                $users = User::whereKey($students->pluck('guardian_id')->unique())->orderBy('name')->get();
                $b = $broadcaster->cardDraft($users, 'Cuentas sin tarjeta de '.$who, $request->user());
                if ($b->total === 0) {
                    $b->forceDelete();

                    return back()->with('ok', 'Todas esas cuentas ya tienen tarjeta guardada: no hay a quién avisar.');
                }

                return redirect('/admin/avisos/'.$b->id)->with('ok', 'Aviso preparado para '.$b->total.' '.($b->total === 1 ? 'cuenta' : 'cuentas').' sin tarjeta. Revísalo: todavía no se ha enviado nada.');

            default: // aviso
                $request->session()->put('aviso_ids', $students->pluck('id')->all());

                return redirect('/admin/avisos/nuevo');
        }
    }

    private function filtered(array $f)
    {
        $f = array_filter($f, fn ($v) => is_string($v) && $v !== '');
        $q = trim((string) ($f['q'] ?? ''));
        $adult = today()->subYears((int) config('school.adult_age'));
        $has = fn (string $k) => $f[$k] ?? null;

        return Student::query()->with('guardian', 'level', 'subscription', 'groups')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhereRaw(full_name_sql().' like ?', [$like])->orWhere('email', 'like', $like)->orWhere('document_number', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('guardian', fn ($g) => $g->where('email', 'like', $like)->orWhere('name', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            ->when($has('estado'), fn ($x, $v) => $x->where('status', $v))
            ->when($has('etiqueta'), fn ($x, $v) => $x->where('tags', 'like', '%"'.str_replace(['%', '_', '"'], '', $v).'"%'))
            ->when($has('modalidad'), fn ($x, $v) => $x->where('modality', $v))
            ->when($has('nivel'), fn ($x, $v) => $v === 'none' ? $x->whereNull('level_id') : $x->where('level_id', $v))
            ->when($has('grupo'), fn ($x, $v) => $v === 'none' ? $x->whereDoesntHave('groups') : $x->whereHas('groups', fn ($g) => $g->whereKey((int) $v)))
            ->when($has('cuota'), fn ($x, $v) => $x->whereHas('subscription', fn ($s) => $s->where('status', $v)))
            ->when($has('plan'), fn ($x, $v) => $x->whereHas('subscription', fn ($s) => $s->where('period', $v)))
            ->when($has('clases'), fn ($x, $v) => $x->whereHas('subscription', fn ($s) => $s->where('weekly', (int) $v)))
            ->when($has('edad') === 'menor', fn ($x) => $x->whereDate('birthdate', '>', $adult))
            ->when($has('edad') === 'adulto', fn ($x) => $x->whereDate('birthdate', '<=', $adult))
            ->when($has('nacimiento') === 'no', fn ($x) => $x->whereNull('birthdate'))
            ->when($has('tarjeta') === 'no', fn ($x) => $x->whereHas('guardian', fn ($g) => $g->whereNull('stripe_pm_id')))
            ->when($has('tarjeta') === 'si', fn ($x) => $x->whereHas('guardian', fn ($g) => $g->whereNotNull('stripe_pm_id')))
            ->when($has('tarjeta') === 'caduca', fn ($x) => $x->whereHas('guardian', fn ($g) => $g->whereIn('card_exp',
                [today()->format('m/Y'), today()->addMonthNoOverflow()->format('m/Y')])))
            ->when($has('desde'), fn ($x, $v) => strtotime($v) ? $x->whereDate('created_at', '>=', $v) : $x)
            ->when($has('hasta'), fn ($x, $v) => strtotime($v) ? $x->whereDate('created_at', '<=', $v) : $x);
    }

    private function export($query, bool $guardians)
    {
        $students = $query->orderBy('first_name')->orderBy('last_name')->get();
        if ($guardians) {
            $rows = $students->groupBy('guardian_id')->map(function ($list) {
                $g = $list->first()->guardian;

                return [
                    'name' => $g->displayName(), 'email' => $g->email, 'phone' => $g->phone, 'tax_id' => $g->tax_id, 'address' => $g->address,
                    'students' => $list->map->fullName()->implode(', '), 'card' => $g->hasCard() ? $g->cardLabel() : '',
                    'fee_eur' => $list->sum(fn ($s) => $s->subscription && $s->subscription->status !== 'cancelled' ? $s->subscription->amount_cents : 0) / 100,
                    'since' => $g->created_at, 'login' => $g->last_login_at,
                ];
            })->values();

            return Xlsx::download('titulares', ['name' => 'Cuenta', 'email' => 'Email', 'phone' => 'Teléfono', 'tax_id' => 'NIF',
                'address' => 'Dirección', 'students' => 'Alumnos', 'card' => 'Tarjeta', 'fee_eur' => 'Cuotas', 'since' => 'Alta',
                'login' => 'Último acceso'], $rows);
        }

        $rows = $students->map(fn (Student $s) => [
            'id' => $s->id, 'first' => $s->first_name, 'last' => $s->last_name, 'birth' => $s->birthdate, 'age' => $s->age(),
            'status' => $s->statusLabel(), 'modality' => modality_label($s->modality), 'level' => $s->level?->name,
            'groups' => $s->groups->map(fn ($g) => DAY_SHORT[$g->weekday].' '.substr($g->starts_at, 0, 5))->implode(', '),
            'plan' => $s->subscription?->planLabel(), 'sub' => $s->subscription?->statusLabel(),
            'fee_eur' => $s->subscription ? $s->subscription->amount_cents / 100 : null, 'next' => $s->subscription?->next_charge_on,
            'guardian' => $s->guardian->displayName(), 'email' => $s->guardian->email, 'phone' => $s->guardian->phone,
            'card' => $s->guardian->hasCard() ? $s->guardian->cardLabel() : '', 'since' => $s->enrolled_on ?? $s->created_at,
            'gender' => Student::GENDERS[$s->gender] ?? null, 'doc_type' => Student::DOCUMENTS[$s->document_type] ?? null,
            'doc' => $s->document_number, 'contact' => $s->contactName(), 'contact_phone' => $s->contact_phone,
            'tags' => implode(', ', $s->tags ?? []), 'notes' => $s->notes,
        ]);

        return Xlsx::download('alumnos', ['id' => 'ID', 'first' => 'Nombre', 'last' => 'Apellidos', 'birth' => 'Nacimiento', 'age' => 'Edad',
            'status' => 'Estado', 'modality' => 'Modalidad', 'level' => 'Nivel', 'groups' => 'Clases', 'plan' => 'Plan', 'sub' => 'Suscripción',
            'fee_eur' => 'Cuota', 'next' => 'Próximo cobro', 'guardian' => 'Cuenta', 'email' => 'Email', 'phone' => 'Teléfono',
            'card' => 'Tarjeta', 'since' => 'Fecha de alta', 'gender' => 'Género', 'doc_type' => 'Tipo de documento', 'doc' => 'Documento',
            'contact' => 'Persona de contacto', 'contact_phone' => 'Teléfono de contacto', 'tags' => 'Etiquetas', 'notes' => 'Notas'], $rows);
    }

    public function create(Request $request)
    {
        $guardian = $request->query('titular') ? User::find($request->query('titular')) : null;

        return view('admin.students.create', [
            'title' => 'Nueva alta', 'guardian' => $guardian, 'prices' => Price::matrix(), 'levels' => Level::ordered(),
            'prorata' => Proration::summary(today()),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email:filter|max:190',
            'name' => 'nullable|string|max:120',
            'phone' => 'nullable|string|max:30',
            'tax_id' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:190',
            'first_name' => 'required|string|max:80',
            'last_name' => 'required|string|max:120',
            'birthdate' => 'nullable|date|before:today',
            'modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'weekly' => 'required|integer|in:1,2',
            'period' => ['required', Rule::in(array_keys(config('school.periods')))],
            'level_id' => 'nullable|exists:levels,id',
            'notes' => 'nullable|string|max:2000',
        ] + self::MORE_RULES + [
            'enrollment' => 'nullable|boolean',
            'send' => 'nullable|boolean',
            'cobro' => 'nullable|in:tarjeta,enmano,pendiente',
            'method' => ['nullable', Rule::in(Billing::MANUAL_METHODS)],
            'manual' => 'nullable|boolean',
            'paid_on' => 'nullable|date|before_or_equal:today',
            'receipt' => 'nullable|boolean',
        ], ['paid_on.before_or_equal' => 'La fecha de pago no puede ser futura.']);
        // El email es del propio alumno si es adulto (o no consta la edad) y no hay persona de contacto.
        $self = (empty($data['birthdate']) || Carbon::parse($data['birthdate'])->age >= config('school.adult_age')) && empty($data['contact_first_name']);

        [$student, $payment] = DB::transaction(function () use ($data, $request, $self) {
            $guardian = User::firstOrNew(['email' => User::normalizeEmail($data['email'])]);
            $guardian->fill(array_filter([
                'name' => $guardian->name ?: ($data['name'] ?? null) ?: $data['first_name'].' '.$data['last_name'], 'phone' => $data['phone'] ?? null,
                'tax_id' => $data['tax_id'] ?? null, 'address' => $data['address'] ?? null,
            ]))->save();
            $student = Student::create([
                'guardian_id' => $guardian->id, 'is_self' => $self,
                'first_name' => $data['first_name'], 'last_name' => $data['last_name'], 'birthdate' => $data['birthdate'] ?? null,
                'email' => $self ? $guardian->email : null, 'modality' => $data['modality'],
                'level_id' => $data['level_id'] ?? null, 'notes' => $data['notes'] ?? null, 'status' => 'pending_payment',
            ] + self::more($data));
            $sub = $this->billing->subscribe($student, (int) $data['weekly'], $data['period']);
            if (($data['cobro'] ?? 'tarjeta') !== 'tarjeta' && $request->boolean('manual')) {
                $sub->update(['billing_mode' => 'manual']);
            }
            $payment = $this->billing->createSignupPayment($guardian, [$student], $request->boolean('enrollment'), Auth::user());

            return [$student, $payment];
        });

        $data['cobro'] ??= 'tarjeta';
        if ($data['cobro'] === 'enmano') {
            $receipt = $request->boolean('receipt');
            $this->billing->markPaid($payment, null, $data['method'] ?? 'efectivo', null, Auth::user(), isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : null, $receipt);
            Audit::log('payment.cash', $payment->refresh()->number, money($payment->amount_cents).' · alta '.$student->fullName());

            return redirect('/admin/alumnos/'.$student->id)->with('ok', 'Alta hecha y cobrada en '.($data['method'] ?? 'efectivo').' el '.fmt_date($payment->paid_at).' ('.money($payment->amount_cents).'). '.($receipt ? 'Recibo enviado a '.$student->guardian->email.'.' : 'No se ha enviado el recibo.'));
        }
        $send = $data['cobro'] === 'tarjeta' && $request->boolean('send');
        if ($send) {
            $this->billing->sendPaymentRequest($payment);
        }

        return redirect('/admin/alumnos/'.$student->id)->with('ok', $send
            ? 'Alta creada. Hemos enviado a '.$student->guardian->email.' el enlace para añadir la tarjeta y pagar '.money($payment->amount_cents).'.'
            : 'Alta creada. El cobro inicial de '.money($payment->amount_cents).' queda pendiente.');
    }

    public function show(Student $student)
    {
        $student->load('guardian.students', 'level', 'subscription', 'groups.level', 'trialSession.group.level');
        $payments = $student->guardian->payments()->whereHas('items', fn ($q) => $q->where('student_id', $student->id))->with('items')->get();
        $groups = ClassGroup::where('active', true)->with('level', 'monitor')->orderBy('modality')->orderBy('weekday')->orderBy('starts_at')->get();
        $trialDates = [];
        foreach ($groups as $g) {
            foreach (array_slice($g->datesBetween(today(), today()->addWeeks(4)), 0, 4) as $d) {
                if (Holiday::onDate($d) || ClassSession::where('class_group_id', $g->id)->where('date', $d->toDateString())->where('cancelled', true)->exists()) {
                    continue; // sin clase ese día
                }
                $trialDates[] = ['group' => $g, 'date' => $d];
            }
        }
        usort($trialDates, fn ($a, $b) => [$a['date']->timestamp, $a['group']->starts_at] <=> [$b['date']->timestamp, $b['group']->starts_at]);

        return view('admin.students.show', [
            'title' => $student->fullName(), 'student' => $student, 'payments' => $payments,
            'groups' => $groups, 'trialDates' => $trialDates, 'levels' => Level::ordered(), 'prices' => Price::matrix(),
            'attendances' => $student->attendances()->with('session.group')->limit(30)->get(),
            'absences' => $student->absences()->with('session.group', 'recoverySession.group')->limit(20)->get(),
            'timeline' => Timeline::for($student),
        ]);
    }

    public function update(Request $request, Student $student)
    {
        $data = $request->validate([
            'first_name' => 'required|string|max:80', 'last_name' => 'required|string|max:120',
            'birthdate' => 'nullable|date|before:today', 'email' => 'nullable|email:filter|max:190', 'phone' => 'nullable|string|max:30',
            'modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'level_id' => 'nullable|exists:levels,id', 'notes' => 'nullable|string|max:2000', 'health_notes' => 'nullable|string|max:500',
        ] + self::MORE_RULES);
        $student->update(self::more($data) + $data + ['image_consent' => $request->boolean('image_consent')]);

        return back()->with('ok', 'Datos del alumno guardados.');
    }

    /** Asigna (o quita) la clase de prueba. */
    public function trial(Request $request, Student $student)
    {
        if (! $request->filled('slot')) {
            $student->update(['trial_session_id' => null]);
            Audit::student($student, 'student.trial', 'Quitada');

            return back()->with('ok', 'Clase de prueba quitada.');
        }
        [$groupId, $date] = explode('|', (string) $request->input('slot')) + [null, null];
        $group = ClassGroup::findOrFail((int) $groupId);
        $session = $group->sessionOn((string) $date);
        if ($session->cancelled || ! $group->active) {
            return back()->with('error', 'Ese día no hay clase ('.($session->cancel_reason ?: 'clase desactivada').'). Elige otra fecha.');
        }
        $student->update(['trial_session_id' => $session->id]);
        Audit::student($student, 'student.trial', $session->label());
        if ($request->boolean('notify')) {
            $this->billing->notify($student->guardian, 'Tu clase de prueba', [
                'Hemos reservado la clase de prueba de '.$student->first_name.':',
                DAY_NAMES[$session->date->dayOfWeekIso].' '.fmt_date($session->date).' a las '.substr($group->starts_at, 0, 5).' · '.modality_label($group->modality).($group->location ? ' · '.$group->location : '').'.',
                'Después de la clase te diremos su nivel y su clase fija.',
            ], url('/app'), 'Ver en mi app');
        }

        return back()->with('ok', 'Clase de prueba asignada: '.$session->label().'.'
            .($request->boolean('notify') ? ' Le hemos avisado a '.$student->guardian->email.'.' : ' No se ha enviado ningún email.'));
    }

    /** Asigna nivel y grupos fijos: el alumno pasa a activo. */
    public function groups(Request $request, Student $student, Enrollment $enrollment)
    {
        $data = $request->validate(['level_id' => 'nullable|exists:levels,id', 'groups' => 'array', 'groups.*' => 'integer|exists:class_groups,id']);
        $ids = array_values(array_unique($data['groups'] ?? []));
        $weekly = $student->subscription?->weekly ?? 1;
        if (count($ids) > $weekly) {
            return back()->with('error', 'Su tarifa es de '.$weekly.' '.($weekly == 1 ? 'clase' : 'clases').' a la semana: elige como máximo '.$weekly.'.');
        }
        if (($data['level_id'] ?? null) && (int) $data['level_id'] !== (int) $student->level_id) {
            $student->update(['level_id' => $data['level_id']]);
            Audit::student($student, 'student.level', Level::find($data['level_id'])?->name);
        }
        $enrollment->setGroups($student, $ids);
        $sent = $ids && $request->boolean('notify');
        if ($sent) {
            $enrollment->notify($student);
        }

        return back()->with('ok', ($ids ? 'Nivel y clases guardados.' : 'Nivel guardado. Ya no tiene ninguna clase fija.')
            .($sent ? ' Le hemos avisado a '.$student->guardian->email.'.' : ' No se ha enviado ningún email.'));
    }

    public function subscription(Request $request, Student $student)
    {
        $sub = $student->subscription;
        abort_unless($sub, 404);
        $data = $request->validate([
            'weekly' => 'required|integer|in:1,2', 'period' => ['required', Rule::in(array_keys(config('school.periods')))],
            'amount' => 'nullable|numeric|min:0|max:10000', 'status' => ['required', Rule::in(array_keys(Subscription::STATUSES))],
            'next_charge_on' => 'nullable|date', 'ends_on' => 'nullable|date', 'billing_mode' => ['required', Rule::in(array_keys(Subscription::MODES))],
        ]);
        $planChanged = $data['weekly'] != $sub->weekly || $data['period'] !== $sub->period;
        $price = Price::for($student->modality, (int) $data['weekly'], $data['period']);
        $amount = ($data['amount'] ?? '') !== '' && ! $planChanged ? (int) round($data['amount'] * 100) : ($price?->amount_cents ?? $sub->amount_cents);
        $sub->update([
            'weekly' => $data['weekly'], 'period' => $data['period'], 'amount_cents' => $amount, 'status' => $data['status'],
            'next_charge_on' => $data['next_charge_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null, 'billing_mode' => $data['billing_mode'],
        ]);
        Audit::student($student, 'student.sub', $sub->planLabel().' · '.money($sub->amount_cents).' · '.$sub->statusLabel());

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

    /** Eliminar (borrado suave): deja de cobrarse y desaparece de listados; pagos y asistencia se conservan. */
    public function destroy(Student $student)
    {
        if ($student->status !== 'cancelled') {
            $this->billing->cancel($student);
        }
        $student->delete();
        Audit::student($student, 'student.remove');

        return redirect('/admin/alumnos')->with('ok', $student->fullName().' eliminado. Sus pagos y su asistencia se conservan.');
    }

    public function reactivate(Student $student)
    {
        $sub = $student->subscription;
        $student->update(['status' => $student->groups()->exists() ? 'active' : 'trial']);
        $sub?->update(['status' => 'active', 'ends_on' => null, 'next_charge_on' => $sub->next_charge_on ?? $this->billing->chargeDateAfter(today()->endOfMonth())]);
        Audit::student($student, 'student.reactivate');

        return back()->with('ok', 'Alumno reactivado. Próximo cobro: '.fmt_date($sub?->refresh()->next_charge_on).'.');
    }
}
