<?php

namespace App\Http\Controllers;

use App\Models\Absence;
use App\Models\ClassGroup;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Agenda;
use App\Services\Billing;
use App\Services\TeamNotifier;
use App\Support\Audit;
use App\Support\Welcome;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/** App del alumno / titular: sus alumnos a cargo, clases, recuperaciones, pagos y perfil. */
class MemberController extends Controller
{
    public function __construct(private Billing $billing, private Agenda $agenda) {}

    private function students()
    {
        return Auth::user()->students()->with('subscription', 'level', 'groups.level', 'trialSession.group')->get();
    }

    private function ownStudent(int $id): Student
    {
        return Auth::user()->students()->whereKey($id)->firstOrFail();
    }

    private function ownAbsence(Absence $absence): Absence
    {
        abort_unless($absence->student && $absence->student->guardian_id === Auth::id(), 404);

        return $absence;
    }

    public function home()
    {
        $user = Auth::user();
        $students = $this->students();
        $open = $user->payments()->whereIn('status', ['pending', 'failed'])->with('items')->get();
        // La próxima clase de toda la cuenta va arriba, en grande; cada alumno enseña las siguientes.
        $next = [];
        $hero = null;
        $credits = collect();
        foreach ($students as $s) {
            $upcoming = array_values(array_filter($s->upcomingSessions(21), fn ($x) => ! $x['absence'] || $x['kind'] === 'recovery'));
            foreach ($upcoming as $i => $x) {
                $ends = $x['date']->copy()->setTimeFromTimeString($x['group']->ends_at);
                if ($x['session']?->cancelled || $ends->isPast()) {
                    continue;
                }
                if (! $hero || $ends->lt($hero['ends'])) {
                    $hero = ['student' => $s, 'ends' => $ends, 'index' => $i] + $x;
                }
                break;
            }
            $next[$s->id] = $upcoming;
            $credits = $credits->concat($s->openAbsences());
        }
        if ($hero) {
            unset($next[$hero['student']->id][$hero['index']]);
        }
        $next = array_map(fn ($list) => array_slice($list, 0, 2), $next);

        return view('member.home', ['title' => 'Inicio', 'students' => $students, 'open' => $open, 'next' => $next, 'hero' => $hero, 'credits' => $credits, 'tab' => 'home',
            // Cuotas puestas para cobrarse con tarjeta y ninguna guardada: el cobro fallaría.
            'cardMissing' => Welcome::needsCard($user) && $students->contains(fn ($s) => $s->status !== 'cancelled' && $s->subscription?->billing_mode === 'card' && in_array($s->subscription->status, ['active', 'past_due'], true))]);
    }

    public function classes()
    {
        $students = $this->students();
        $agenda = [];
        foreach ($students as $s) {
            $agenda[$s->id] = [
                'sessions' => $s->upcomingSessions(until: $s->classHorizon()),
                'until' => $s->classHorizon(),
                'credits' => $s->openAbsences(),
                'used' => $s->absencesInMonth(now()),
            ];
        }

        return view('member.classes', ['title' => 'Clases', 'students' => $students, 'agenda' => $agenda, 'tab' => 'classes', 'agendaSvc' => $this->agenda]);
    }

    public function cancel(Request $request, int $student)
    {
        $student = $this->ownStudent($student);
        $group = $student->groups()->findOrFail((int) $request->input('group'));
        // Solo un día real de esa clase y dentro de lo que la familia ve en su app.
        try {
            $date = Carbon::parse((string) $request->input('date'))->startOfDay();
        } catch (Throwable $e) {
            abort(404);
        }
        if ($date->dayOfWeekIso !== (int) $group->weekday || $date->lt(today()) || $date->gt($student->classHorizon())) {
            return back()->with('error', 'Esa clase todavía no se puede avisar: solo las que ves en tu lista.');
        }
        [$ok, $msg] = $this->agenda->cancel($student, $group->sessionOn($date));

        return back()->with($ok ? 'ok' : 'error', $msg);
    }

    public function undo(Absence $absence)
    {
        [$ok, $msg] = $this->agenda->undoCancel($this->ownAbsence($absence));

        return back()->with($ok ? 'ok' : 'error', $msg);
    }

    public function recoverForm(Request $request, Absence $absence)
    {
        $absence = $this->ownAbsence($absence);
        if (! $absence->isOpen()) {
            return redirect('/app/clases')->with('error', 'Esta recuperación ya está usada o ha caducado.');
        }
        $student = $absence->student;
        $modality = in_array($request->query('m'), array_keys(config('school.modalities')), true) ? $request->query('m') : $student->modality;
        $options = $this->agenda->recoveryOptions($student, $absence->recover_until, $modality);

        return view('member.recover', [
            'title' => 'Recuperar clase', 'absence' => $absence, 'student' => $student, 'options' => $options,
            'modality' => $modality, 'tab' => 'classes',
        ]);
    }

    public function recover(Request $request, Absence $absence)
    {
        $absence = $this->ownAbsence($absence);
        // La clase elegida llega como «clase|fecha»: el registro de ese día se crea ahora, al reservar.
        [$groupId, $day] = array_pad(explode('|', (string) $request->input('slot'), 2), 2, '');
        $group = ClassGroup::where('active', true)->findOrFail((int) $groupId);
        try {
            $date = Carbon::parse($day)->startOfDay();
        } catch (Throwable $e) {
            abort(404);
        }
        abort_unless($day !== '' && $date->dayOfWeekIso === (int) $group->weekday && $date->gte(today()), 404);
        [$ok, $msg] = $this->agenda->bookRecovery($absence, $group->sessionOn($date));

        return $ok ? redirect('/app/clases')->with('ok', $msg) : back()->with('error', $msg);
    }

    public function unrecover(Absence $absence)
    {
        [$ok, $msg] = $this->agenda->cancelRecovery($this->ownAbsence($absence));

        return back()->with($ok ? 'ok' : 'error', $msg);
    }

    public function payments()
    {
        $user = Auth::user();
        $payments = $user->payments()->with('items')->where('status', '!=', 'void')->get();

        return view('member.payments', ['title' => 'Pagos', 'payments' => $payments, 'students' => $this->students(), 'tab' => 'payments',
            'needsCard' => Welcome::needsCard($user)]);
    }

    /** La familia escribe un código de descuento: vale desde la próxima cuota y ahora no se cobra nada. */
    public function redeem(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:40', 'student' => 'required|integer'],
            ['code.required' => 'Escribe el código de descuento.', 'student.required' => 'Elige para quién es el descuento.']);
        $student = $this->ownStudent((int) $data['student']);
        if ($why = $this->locked($student)) {
            return back()->withInput()->with('error', $why);
        }
        $discount = Discount::byCode($data['code']);
        if ($why = $discount ? $discount->assignTo($student, 'app') : 'Ese código no existe o ya no se puede usar. Revisa que esté bien escrito.') {
            return back()->withInput()->with('error', $why);
        }
        $sub = $student->subscription()->first();
        Audit::student($student, 'student.discount', $discount->label().' · '.$discount->durationHint().' · con el código '.$discount->code.' desde la app · queda en '.money($sub->amount_cents));
        $whose = $student->is_self ? 'tu cuota' : 'la cuota de '.$student->first_name;

        return back()->with('ok', 'Código '.$discount->code.' aplicado: '.$whose.' queda en '.money($sub->amount_cents).' '
            .($discount->isOnce() ? 'solo en el próximo cobro' : 'desde el próximo cobro').($sub->next_charge_on ? ' ('.fmt_date($sub->next_charge_on).')' : '').'. Ahora no se cobra nada.');
    }

    /* ---------------- Forma de pago y baja, por alumno ---------------- */

    /** Por qué no puede cambiar nada de la cuota desde la app (null si puede). */
    private function locked(Student $student): ?string
    {
        $sub = $student->subscription;

        return match (true) {
            ! $sub || $student->status === 'cancelled' || $sub->status === 'cancelled' => $student->first_name.' ya está de baja.',
            (bool) $sub->ends_on => 'La baja está tramitada para el '.fmt_date($sub->ends_on).'. Si quieres seguir, anúlala primero.',
            ! in_array($sub->status, ['active', 'paused'], true) => 'Hay una cuota pendiente de pago. Cuando esté pagada podrás hacerlo desde aquí; si necesitas ayuda, escríbenos.',
            default => null,
        };
    }

    public function planForm(int $student)
    {
        $student = $this->ownStudent($student);
        $sub = $student->subscription;
        $options = [];
        if ($sub && ! $this->locked($student)) {
            foreach (array_keys(config('school.periods')) as $period) {
                if ($change = $this->billing->planChange($sub, $period)) {
                    $options[$period] = $change;
                }
            }
        }

        return view('member.plan', ['title' => 'Forma de pago', 'student' => $student, 'sub' => $sub, 'options' => $options,
            'locked' => $this->locked($student), 'tab' => 'payments']);
    }

    public function plan(Request $request, int $student)
    {
        $student = $this->ownStudent($student);
        if ($why = $this->locked($student)) {
            return redirect('/app/pagos')->with('error', $why);
        }
        $sub = $student->subscription;
        $data = $request->validate(['period' => ['required', Rule::in(array_keys(config('school.periods')))]], ['period.required' => 'Elige una forma de pago.']);
        $change = $this->billing->planChange($sub, $data['period']);
        if (! $change) {
            return back()->with('error', 'Ahora mismo no hay tarifa para esa forma de pago. Escríbenos y lo vemos.');
        }
        $before = $sub->next_period;
        $this->billing->requestPlanChange($student, $data['period']);
        $whose = $student->is_self ? 'tu cuota' : 'la cuota de '.$student->first_name;
        if ($data['period'] === $sub->period) {
            return redirect('/app/pagos')->with('ok', $before ? 'Cambio anulado: '.$whose.' sigue siendo '.mb_strtolower(period_label($sub->period)).'.' : 'No cambia nada: '.$whose.' ya es '.mb_strtolower(period_label($sub->period)).'.');
        }

        return redirect('/app/pagos')->with('ok', 'Hecho. Desde el '.fmt_date($change['on']).' '.$whose.' será '.mb_strtolower(period_label($data['period']))
            .': ese día se cobran '.money($change['first']).($change['partial'] ? ' y después '.money($change['regular']).' cada vez' : '').'. Hasta entonces no cambia nada ni se cobra nada.');
    }

    public function leaveForm(int $student)
    {
        $student = $this->ownStudent($student);
        $sub = $student->subscription;
        $end = $sub?->current_period_end && ! $sub->current_period_end->lt(today()) ? $sub->current_period_end : null;

        return view('member.leave', ['title' => 'Baja', 'student' => $student, 'sub' => $sub, 'end' => $end,
            'locked' => $this->locked($student), 'tab' => 'payments',
            'reasons' => array_diff_key(Student::LEAVE_REASONS, ['impago' => 1])]);
    }

    public function leave(Request $request, int $student)
    {
        $student = $this->ownStudent($student);
        if ($why = $this->locked($student)) {
            return redirect('/app/pagos')->with('error', $why);
        }
        $data = $request->validate([
            'reason' => ['required', Rule::in(array_keys(array_diff_key(Student::LEAVE_REASONS, ['impago' => 1])))], 'note' => 'nullable|string|max:190',
        ], ['reason.required' => 'Dinos el motivo, aunque sea «Otro motivo».']);
        $end = $this->billing->scheduleLeave($student, $data['reason'], $data['note'] ?? null, 'pedida desde la app');
        $who = $student->is_self ? 'Puedes' : $student->first_name.' puede';
        $this->billing->notify(Auth::user(), 'Baja tramitada', $end ? [
            'Hemos tramitado la baja de '.$student->first_name.'. '.$who.' seguir viniendo a clase hasta el '.fmt_date($end).', que es lo que ya está pagado.',
            'No se cobrará ninguna cuota más. Si cambias de idea antes de esa fecha, puedes anular la baja desde la app, en Pagos.',
        ] : [
            'Hemos tramitado la baja de '.$student->first_name.' desde hoy. No se cobrará ninguna cuota más.',
            'Si más adelante queréis volver, escríbenos y lo arreglamos.',
        ], url('/app/pagos'), 'Abrir mi app');
        TeamNotifier::leave($student->refresh(), $end);

        return redirect('/app/pagos')->with('ok', ($end
            ? 'Baja tramitada. '.$who.' seguir viniendo hasta el '.fmt_date($end).' y no se cobrará ninguna cuota más.'
            : 'Baja tramitada desde hoy. No se cobrará ninguna cuota más.').' Te hemos enviado un email de confirmación y hemos avisado a la escuela.');
    }

    /** Anula una baja que aún no ha llegado. */
    public function stay(int $student)
    {
        $student = $this->ownStudent($student);
        $sub = $student->subscription;
        if (! $sub || ! $sub->ends_on || $sub->status === 'cancelled' || $student->status === 'cancelled') {
            return redirect('/app/pagos')->with('error', 'No hay ninguna baja pendiente que anular.');
        }
        $this->billing->undoLeave($student, 'desde la app');
        TeamNotifier::leave($student->refresh(), null, true);

        return redirect('/app/pagos')->with('ok', 'Baja anulada: '.($student->is_self ? 'sigues' : $student->first_name.' sigue').' en la escuela. El próximo cobro será el '
            .fmt_date($student->subscription->next_charge_on).'. Hemos avisado a la escuela.');
    }

    public function receipt(Payment $payment)
    {
        abort_unless($payment->user_id === Auth::id() && $payment->number, 404);

        return $this->billing->receiptPdf($payment)->download('recibo-'.$payment->number.'.pdf');
    }

    public function profile()
    {
        return view('member.profile', [
            'title' => 'Mi cuenta', 'user' => Auth::user(), 'students' => $this->students(), 'tab' => 'profile',
            'stripeJs' => Billing::stripeConfigured(), 'debt' => (int) Auth::user()->payments()->where('status', 'failed')->sum('amount_cents'),
        ]);
    }

    public function saveProfile(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => 'required|string|max:30',
            'tax_id' => 'nullable|string|max:20', 'address' => 'nullable|string|max:190',
        ]);
        Auth::user()->update($data);

        return back()->with('ok', 'Datos guardados.');
    }

    /** SetupIntent para cambiar la tarjeta. */
    public function cardIntent(Request $request)
    {
        abort_unless(Billing::stripeConfigured(), 503);
        try {
            $intent = $this->billing->stripe()->setupIntents->create([
                'customer' => $this->billing->ensureCustomer(Auth::user()),
                'allowed_payment_method_types' => ['card'], 'usage' => 'off_session',
            ]);
        } catch (Throwable $e) {
            Log::error('SetupIntent: '.$e->getMessage());

            return response()->json(['error' => 'No se pudo iniciar el cambio de tarjeta.'], 502);
        }

        return response()->json(['clientSecret' => $intent->client_secret, 'publishableKey' => config('services.stripe.key'),
            'returnUrl' => url($request->query('desde') === 'bienvenida' ? '/app/bienvenida' : '/app/perfil?tarjeta=1')]);
    }

    public function cardConfirm(Request $request)
    {
        $user = Auth::user();
        try {
            $intent = $this->billing->stripe()->setupIntents->retrieve((string) $request->input('setup_intent'));
        } catch (Throwable $e) {
            return response()->json(['error' => 'No se encontró la tarjeta.'], 404);
        }
        abort_unless($intent->customer === $user->stripe_customer_id && $intent->status === 'succeeded', 422);
        $this->billing->rememberCard($user, (string) $intent->payment_method);
        Welcome::markDone('tarjeta');
        // Con tarjeta guardada, las cuotas que se pagaban en mano pasan a cobrarse solas. Guardarla no cobra nada.
        foreach ($user->students()->where('status', '!=', 'cancelled')->with('subscription')->get() as $student) {
            if ($student->subscription && $student->subscription->billing_mode === 'manual' && $student->subscription->status !== 'cancelled') {
                $student->subscription->update(['billing_mode' => 'card']);
                Audit::student($student, 'student.card', 'Guarda una tarjeta en la app: sus cuotas pasan a cobrarse solas');
            }
        }
        // Cobros rechazados pendientes: se reintentan con la tarjeta nueva.
        foreach ($user->payments()->where('status', 'failed')->get() as $payment) {
            $this->billing->chargeOffSession($payment);
        }

        return response()->json(['ok' => true, 'card' => $user->refresh()->cardLabel()]);
    }
}
