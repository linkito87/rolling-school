<?php

namespace App\Http\Controllers;

use App\Models\Absence;
use App\Models\ClassSession;
use App\Models\Payment;
use App\Models\Student;
use App\Services\Agenda;
use App\Services\Billing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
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

        return view('member.home', ['title' => 'Inicio', 'students' => $students, 'open' => $open, 'next' => $next, 'hero' => $hero, 'credits' => $credits, 'tab' => 'home']);
    }

    public function classes()
    {
        $students = $this->students();
        $agenda = [];
        foreach ($students as $s) {
            $agenda[$s->id] = [
                'sessions' => $s->upcomingSessions(35),
                'credits' => $s->openAbsences(),
                'used' => $s->absencesInMonth(now()),
            ];
        }

        return view('member.classes', ['title' => 'Clases', 'students' => $students, 'agenda' => $agenda, 'tab' => 'classes', 'agendaSvc' => $this->agenda]);
    }

    public function cancel(Request $request, int $student)
    {
        $student = $this->ownStudent($student);
        $session = $student->groups()->findOrFail((int) $request->input('group'))->sessionOn((string) $request->input('date'));
        [$ok, $msg] = $this->agenda->cancel($student, $session);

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
        $session = ClassSession::with('group')->findOrFail((int) $request->input('session'));
        [$ok, $msg] = $this->agenda->bookRecovery($absence, $session);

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

        return view('member.payments', ['title' => 'Pagos', 'payments' => $payments, 'students' => $this->students(), 'tab' => 'payments']);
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
            'stripeJs' => Billing::stripeConfigured(),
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
    public function cardIntent()
    {
        abort_unless(Billing::stripeConfigured(), 503);
        try {
            $intent = $this->billing->stripe()->setupIntents->create([
                'customer' => $this->billing->ensureCustomer(Auth::user()),
                'payment_method_types' => ['card'], 'usage' => 'off_session',
            ]);
        } catch (Throwable $e) {
            Log::error('SetupIntent: '.$e->getMessage());

            return response()->json(['error' => 'No se pudo iniciar el cambio de tarjeta.'], 502);
        }

        return response()->json(['clientSecret' => $intent->client_secret, 'publishableKey' => config('services.stripe.key'),
            'returnUrl' => url('/app/perfil?tarjeta=1')]);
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
        // Cobros fallidos pendientes: se reintentan con la tarjeta nueva.
        foreach ($user->payments()->where('status', 'failed')->get() as $payment) {
            $this->billing->chargeOffSession($payment);
        }

        return response()->json(['ok' => true, 'card' => $user->refresh()->cardLabel()]);
    }
}
