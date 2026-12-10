<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Discount;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Price;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing;
use App\Services\Broadcaster;
use App\Services\Enrollment;
use App\Services\LoginService;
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

        $paused = $live()->whereHas('subscription', fn ($q) => $q->where('status', 'paused'))->count();

        return array_values(array_filter([
            ['En alta', [], $live()->count()],
            ['Sin clase fija', ['estado' => 'active', 'grupo' => 'none'], Student::where('status', 'active')->whereDoesntHave('groups')->count()],
            ['Prueba por asignar', ['estado' => 'trial'], Student::where('status', 'trial')->count()],
            ['Pendientes de pago', ['estado' => 'pending_payment'], Student::where('status', 'pending_payment')->count()],
            ['Impagados', ['cuota' => 'past_due'], $live()->whereHas('subscription', fn ($q) => $q->where('status', 'past_due'))->count()],
            $paused ? ['Cuota en pausa', ['cuota' => 'paused'], $paused] : null,
            ['Sin tarjeta', ['estado' => 'active', 'tarjeta' => 'no'], Student::where('status', 'active')->whereHas('guardian', fn ($g) => $g->whereNull('stripe_pm_id'))->count()],
            ['Sin fecha de nacimiento', ['nacimiento' => 'no'], $live()->whereNull('birthdate')->count()],
            ['De baja', ['estado' => 'cancelled'], Student::where('status', 'cancelled')->count()],
            ['Todos', ['estado' => 'todos'], Student::count()],
        ]));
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
        // Al buscar sin elegir estado, se avisa si además hay coincidencias entre las bajas.
        $f = $request->query();
        $inLeave = trim((string) $request->query('q')) !== '' && ! $request->query('estado') && ! $request->query('motivo')
            ? $this->filtered(['estado' => 'cancelled'] + (is_array($f) ? $f : []))->count() : 0;

        return view('admin.students.index', [
            'title' => 'Alumnos', 'students' => $students, 'levels' => Level::ordered(), 'sort' => $sort, 'dir' => $dir,
            'tags' => Student::whereNotNull('tags')->pluck('tags')->flatten()->unique()->sort()->values(),
            'groups' => ClassGroup::where('active', true)->with('level')->withCount('activeStudents')->orderBy('weekday')->orderBy('starts_at')->get(),
            'quick' => self::quick(), 'discounts' => Discount::ordered(), 'inLeave' => $inLeave,
        ]);
    }

    /** Acciones sobre varios alumnos a la vez: los marcados o todos los del filtro. */
    public function bulk(Request $request, Enrollment $enrollment, Broadcaster $broadcaster)
    {
        $data = $request->validate([
            'action' => 'required|in:clase,etiqueta,tarjeta,aviso,descuento', 'discount_id' => 'nullable|integer|exists:discounts,id', 'discount_until' => 'nullable|date', 'ids' => 'array', 'ids.*' => 'integer', 'todos' => 'nullable|boolean',
            'filtro' => 'nullable|string|max:2000', 'group_id' => 'nullable|integer|exists:class_groups,id', 'level_id' => 'nullable|integer|exists:levels,id',
            'tag' => 'nullable|string|max:40', 'tag_mode' => 'nullable|in:add,remove',
        ]);
        if ($request->boolean('todos')) {
            parse_str((string) ($data['filtro'] ?? ''), $filter);
            $students = $this->filtered($filter)->get();
        } else {
            $students = Student::with('guardian', 'subscription.discount', 'groups')->whereKey($data['ids'] ?? [])->get();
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

            case 'descuento':
                $discount = ! empty($data['discount_id']) ? Discount::find($data['discount_id']) : null;
                $until = ! empty($data['discount_until']) ? Carbon::parse($data['discount_until']) : null;
                $done = 0;
                $left = 0; // se quedan sin él porque el descuento ya no tiene usos libres
                foreach ($students as $s) {
                    if (! $s->subscription || $s->status === 'cancelled' || (int) $s->subscription->discount_id === (int) $discount?->id) {
                        continue;
                    }
                    if ($discount) {
                        if ($discount->assignTo($s, 'team', $until)) {
                            $left++;

                            continue;
                        }
                        $s->unsetRelation('subscription');
                    } else {
                        $s->subscription->setDiscount(null);
                    }
                    Audit::student($s, 'student.discount', $discount ? $discount->label().' · queda en '.money($s->subscription->amount_cents) : 'Quitado: vuelve a '.money($s->subscription->amount_cents));
                    $done++;
                }
                $out = $left ? ' '.($left === 1 ? '1 alumno se queda' : $left.' alumnos se quedan').' sin él: el descuento ya ha gastado sus usos ('.$discount->usesLabel().'). Súbele el máximo en Tarifas y condiciones.' : '';

                return back()->with($done || ! $left ? 'ok' : 'error', ($discount ? 'Descuento '.$discount->label().' aplicado a ' : 'Descuento quitado a ').$done.' '.($done === 1 ? 'alumno' : 'alumnos')
                    .'. Vale desde la próxima cuota; lo ya cobrado no cambia.'.$out.' No se ha enviado ningún email.');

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

        return Student::query()->with('guardian', 'level', 'subscription.discount', 'groups')
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
                $query->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)
                    ->orWhereRaw(full_name_sql().' like ?', [$like])->orWhere('email', 'like', $like)->orWhere('document_number', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhereHas('guardian', fn ($g) => $g->where('email', 'like', $like)->orWhere('name', 'like', $like)->orWhere('phone', 'like', $like)));
            })
            // Sin elegir estado se ven los que están en alta: las bajas solo salen si se piden («De baja», «Todos» o un motivo de baja).
            ->when(! $has('estado') && ! $has('motivo'), fn ($x) => $x->where('status', '!=', 'cancelled'))
            ->when($has('estado') && $has('estado') !== 'todos', fn ($x) => $x->where('status', $has('estado')))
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
            ->when($has('descuento'), fn ($x, $v) => $x->whereHas('subscription', fn ($q) => $v === 'si' ? $q->whereNotNull('discount_id') : $q->where('discount_id', (int) $v)))
            ->when($has('motivo'), fn ($x, $v) => $x->where('cancel_reason', $v))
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
            'discount' => $s->subscription?->discount_id ? $s->subscription->discount?->label() : null,
            'left' => $s->cancelled_on, 'why' => $s->leaveReason(),
            'guardian' => $s->guardian->displayName(), 'email' => $s->guardian->email, 'phone' => $s->guardian->phone,
            'card' => $s->guardian->hasCard() ? $s->guardian->cardLabel() : '', 'since' => $s->enrolled_on ?? $s->created_at,
            'gender' => Student::GENDERS[$s->gender] ?? null, 'doc_type' => Student::DOCUMENTS[$s->document_type] ?? null,
            'doc' => $s->document_number, 'contact' => $s->contactName(), 'contact_phone' => $s->contact_phone,
            'tags' => implode(', ', $s->tags ?? []), 'notes' => $s->notes,
        ]);

        return Xlsx::download('alumnos', ['id' => 'ID', 'first' => 'Nombre', 'last' => 'Apellidos', 'birth' => 'Nacimiento', 'age' => 'Edad',
            'status' => 'Estado', 'modality' => 'Modalidad', 'level' => 'Nivel', 'groups' => 'Clases', 'plan' => 'Plan', 'sub' => 'Suscripción',
            'fee_eur' => 'Cuota', 'discount' => 'Descuento', 'next' => 'Próximo cobro', 'guardian' => 'Cuenta', 'email' => 'Email', 'phone' => 'Teléfono',
            'card' => 'Tarjeta', 'since' => 'Fecha de alta', 'gender' => 'Género', 'doc_type' => 'Tipo de documento', 'doc' => 'Documento',
            'contact' => 'Persona de contacto', 'contact_phone' => 'Teléfono de contacto', 'tags' => 'Etiquetas',
            'left' => 'Fecha de baja', 'why' => 'Motivo de baja', 'notes' => 'Notas'], $rows);
    }

    public function create(Request $request)
    {
        $guardian = $request->query('titular') ? User::find($request->query('titular')) : null;

        return view('admin.students.create', [
            'title' => 'Nueva alta', 'guardian' => $guardian, 'prices' => Price::matrix(), 'levels' => Level::ordered(),
            'prorata' => Proration::summary(today()), 'discounts' => Discount::ordered(),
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
            'discount_id' => 'nullable|integer|exists:discounts,id,deleted_at,NULL',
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
        if (! empty($data['discount_id']) && ($chosen = Discount::find($data['discount_id'])) && $chosen->isSpent()) {
            return back()->withInput()->with('error', 'El descuento «'.$chosen->name.'» ya ha gastado sus usos ('.$chosen->usesLabel().'). Elige otro o súbele el máximo en Tarifas y condiciones.');
        }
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
            if (! empty($data['discount_id']) && ($discount = Discount::find($data['discount_id'])) && ! $discount->assignTo($student)) {
                $sub->refresh();
                Audit::student($student, 'student.discount', $discount->label().' · '.$discount->durationHint().' · en el alta');
            }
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
        $student->load('guardian.students', 'level', 'subscription.discount', 'groups.level', 'trialSession.group.level');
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
            'attendances' => $student->attendances()->with('session.group.level')->limit(30)->get(),
            'allGroups' => ClassGroup::with('level')->where('active', true)->orderBy('weekday')->orderBy('starts_at')->get(),
            'absences' => $student->absences()->with('session.group', 'recoverySession.group')->limit(20)->get(),
            'timeline' => Timeline::for($student), 'discounts' => Discount::ordered(),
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
        $was = $student->modality;
        $student->update(self::more($data) + $data + ['image_consent' => $request->boolean('image_consent')]);
        // Otra modalidad puede tener otra tarifa: la cuota se pone sola en la vigente.
        $note = '';
        $sub = $student->subscription;
        if ($was !== $student->modality && $sub && $sub->status !== 'cancelled' && $sub->setRelation('student', $student)->reprice()) {
            Audit::student($student, 'student.sub', 'Cambia de modalidad: '.$sub->planLabel().' · '.money($sub->amount_cents));
            $note = ' Con la modalidad nueva su cuota pasa a '.money($sub->amount_cents).'.'.$this->signupNote($student);
        }

        return back()->with('ok', 'Datos del alumno guardados.'.$note);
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
            'reprice' => 'nullable|boolean', 'status' => ['required', Rule::in(array_keys(Subscription::STATUSES))],
            'next_charge_on' => 'nullable|date', 'ends_on' => 'nullable|date', 'billing_mode' => ['required', Rule::in(array_keys(Subscription::MODES))],
            'discount_id' => 'nullable|integer|exists:discounts,id', 'discount_until' => 'nullable|date',
        ]);
        $planChanged = $data['weekly'] != $sub->weekly || $data['period'] !== $sub->period;
        // La cuota no se escribe a mano: sale de Tarifas (modalidad, clases y forma de pago) y, encima, el descuento.
        // Si no cambia el plan conserva la que tiene, salvo que se pida pasarla a la tarifa vigente.
        $list = $sub->listCents((int) $data['weekly'], $data['period']);
        if ($planChanged && $list === null) {
            return back()->withInput()->with('error', 'No hay tarifa para '.$data['weekly'].' '.($data['weekly'] == 1 ? 'clase' : 'clases').' a la semana con pago '.mb_strtolower(period_label($data['period'])).'. Créala en Tarifas y condiciones.');
        }
        $base = ($planChanged || $request->boolean('reprice')) && $list !== null ? $list : $sub->baseCents();
        // Un descuento eliminado solo vale si es el que ya tenía (lo conserva hasta que se le quite aquí).
        $discount = ! empty($data['discount_id']) ? Discount::withTrashed()->find($data['discount_id']) : null;
        if ($discount?->trashed() && (int) $discount->id !== (int) $sub->discount_id) {
            $discount = null;
        }
        $before = $sub->discount_id;
        // Uno distinto del que tenía gasta un uso: si ya no le quedan, no se toca nada.
        if ($discount && (int) $discount->id !== (int) $before && ($why = $discount->refusalFor($student))) {
            return back()->withInput()->with('error', $why);
        }
        $sub->update([
            'weekly' => $data['weekly'], 'period' => $data['period'], 'status' => $data['status'],
            'next_charge_on' => $data['next_charge_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null, 'billing_mode' => $data['billing_mode'],
            // Si el admin cambia el periodo, eso manda sobre el cambio que hubiera pedido la familia en la app.
            'next_period' => $data['period'] !== $sub->period ? null : $sub->next_period,
        ]);
        $sub->setDiscount($discount, ! empty($data['discount_until']) ? Carbon::parse($data['discount_until']) : null, $base);
        if ($data['status'] !== 'paused') {
            $sub->update(['paused_until' => null, 'pause_reason' => null]);
        }
        Audit::student($student, 'student.sub', $sub->planLabel().' · '.money($sub->amount_cents).' · '.$sub->statusLabel());
        if ((int) $before !== (int) $sub->discount_id) {
            Audit::student($student, 'student.discount', $discount ? $discount->label().' · queda en '.money($sub->amount_cents) : 'Quitado: vuelve a '.money($sub->amount_cents));
        }

        return back()->with('ok', 'Suscripción actualizada: '.money($sub->amount_cents).' cada periodo'.($discount ? ' con el descuento '.$discount->label() : '').'.'
            .$this->signupNote($student).' No se ha enviado ningún email.');
    }

    /** Si el alta sigue sin pagar, su cobro se recalcula con la suscripción nueva y se dice cómo queda. */
    private function signupNote(Student $student): string
    {
        $open = $this->billing->openSignup($student);
        if (! $open) {
            return '';
        }
        $was = $open->amount_cents;
        $now = $this->billing->recalc($open);

        return ' El cobro del alta, que sigue pendiente, '.($now !== $was ? 'pasa de '.money($was).' a '.money($now) : 'se queda en '.money($now))
            .': el enlace de pago que ya tiene la familia sigue valiendo.';
    }

    /** Pasa el alumno a otra cuenta (otro email de acceso). Los pagos ya hechos se quedan en la cuenta anterior. */
    public function moveAccount(Request $request, Student $student, LoginService $login)
    {
        $data = $request->validate([
            'email' => 'required|email|max:190', 'name' => 'nullable|string|max:120', 'phone' => 'nullable|string|max:30',
        ], ['email.required' => 'Escribe el email de la cuenta a la que pasa.']);
        $email = mb_strtolower(trim($data['email']));
        $from = $student->guardian;
        if ($email === mb_strtolower($from->email)) {
            return back()->with('error', 'Ya está en esa cuenta.');
        }
        $to = User::where('email', $email)->first();
        if (! $to) {
            if (empty($data['name'])) {
                return back()->withInput()->with('error', 'No hay ninguna cuenta con '.$email.'. Para crearla, escribe también el nombre de la persona.');
            }
            $to = User::create(['email' => $email, 'name' => trim($data['name']), 'phone' => $data['phone'] ?? null, 'role' => 'member']);
        }
        $student->update(['guardian_id' => $to->id, 'is_self' => $request->boolean('is_self')]);
        Audit::student($student, 'student.move', 'De '.$from->email.' a '.$to->email);
        $sent = $request->boolean('notify') && ! $to->isStaff();
        if ($sent) {
            $login->sendLink($to);
        }

        return redirect('/admin/alumnos/'.$student->id.'?tab=acceso')->with('ok', $student->first_name.' pasa a la cuenta '.$to->email.'. Los pagos y recibos anteriores siguen en '.$from->email.'.'
            .($to->hasCard() ? '' : ' La cuenta nueva no tiene tarjeta guardada: pídesela antes del próximo cobro.')
            .($sent ? ' Le hemos enviado un enlace de acceso.' : ' No se ha enviado ningún email.'));
    }

    /** Pausa la cuota hasta un mes: no se cobra y conserva su plaza. */
    public function pause(Request $request, Student $student)
    {
        $sub = $student->subscription;
        abort_unless($sub, 404);
        $data = $request->validate(['until' => 'required|date_format:Y-m', 'reason' => 'nullable|string|max:190'], ['until.required' => 'Elige el mes en que vuelve.']);
        $month = Carbon::createFromFormat('Y-m-d', $data['until'].'-01')->startOfDay();
        $unpaid = $sub->current_period_end?->isFuture() ? $sub->current_period_end->copy()->addDay()->startOfMonth() : today()->startOfMonth()->addMonth();
        if ($month->lte($unpaid)) {
            return back()->with('error', 'Elige un mes posterior a '.fmt_month($unpaid).': hasta entonces ya tiene la cuota pagada o se cobraría con normalidad.');
        }
        if (! in_array($sub->status, ['active', 'paused'], true)) {
            return back()->with('error', 'Solo se puede pausar una cuota activa.');
        }
        $this->billing->pause($student, $month, $data['reason'] ?? null);
        $next = $sub->refresh()->next_charge_on;
        $sent = $request->boolean('notify');
        if ($sent) {
            $this->billing->notify($student->guardian, 'Cuota en pausa hasta '.fmt_month($month), [
                'Hemos dejado en pausa la cuota de '.$student->first_name.'. No se cobrará nada hasta '.fmt_month($month).'.',
                'Conserva su plaza en clase. El siguiente cobro será el '.fmt_date($next).'.',
                'Si vuelve antes, dínoslo y la reactivamos.',
            ], url('/app'), 'Abrir mi app');
        }

        return back()->with('ok', 'Cuota en pausa hasta '.fmt_month($month).'. Próximo cobro: '.fmt_date($next).'.'
            .($sent ? ' Le hemos avisado a '.$student->guardian->email.'.' : ' No se ha enviado ningún email.'));
    }

    public function resume(Student $student)
    {
        abort_unless($student->subscription?->status === 'paused', 404);
        $this->billing->resume($student);

        return back()->with('ok', 'Cuota activa de nuevo. Próximo cobro: '.fmt_date($student->subscription->refresh()->next_charge_on).'. No se ha enviado ningún email.');
    }

    public function cancel(Request $request, Student $student)
    {
        $data = $request->validate(['when' => 'nullable|in:end,now', 'reason' => ['nullable', Rule::in(array_keys(Student::LEAVE_REASONS))], 'note' => 'nullable|string|max:190']);
        $sent = $request->boolean('notify');
        $sub = $student->subscription;
        if (($data['when'] ?? 'now') === 'end' && $sub?->current_period_end && ! $sub->current_period_end->lt(today())) {
            $this->billing->scheduleLeave($student, $data['reason'] ?? null, $data['note'] ?? null);
            if ($sent) {
                $this->billing->notify($student->guardian, 'Baja tramitada', [
                    'Hemos tramitado la baja de '.$student->first_name.'. Puede seguir viniendo a clase hasta el '.fmt_date($sub->current_period_end).'.',
                    'No se cobrará ninguna cuota más. Si cambias de idea, escríbenos antes de esa fecha.',
                ]);
            }

            return back()->with('ok', 'Baja programada para el '.fmt_date($sub->current_period_end).'. No se cobrarán más cuotas.'
                .($sent ? ' Le hemos avisado a '.$student->guardian->email.'.' : ' No se ha enviado ningún email.'));
        }
        $this->billing->cancel($student, $data['reason'] ?? null, $data['note'] ?? null);
        if ($sent) {
            $this->billing->notify($student->guardian, 'Baja tramitada', [
                'Hemos tramitado la baja de '.$student->first_name.' en Rolling School. No se cobrará ninguna cuota más.',
                'Gracias por haber patinado con nosotros. Si quieres volver, aquí estaremos.',
            ]);
        }

        return back()->with('ok', 'Alumno dado de baja.'.($sent ? ' Le hemos avisado a '.$student->guardian->email.'.' : ' No se ha enviado ningún email.'));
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
        $student->update(['status' => $student->groups()->exists() ? 'active' : 'trial', 'cancel_reason' => null, 'cancel_note' => null, 'cancelled_on' => null]);
        $sub?->update(['status' => 'active', 'ends_on' => null, 'next_charge_on' => $sub->next_charge_on ?? $this->billing->chargeDateAfter(today()->endOfMonth())]);
        Audit::student($student, 'student.reactivate');

        return back()->with('ok', 'Alumno reactivado. Próximo cobro: '.fmt_date($sub?->refresh()->next_charge_on).'.');
    }
}
