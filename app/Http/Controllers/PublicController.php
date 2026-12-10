<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Price;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing;
use App\Services\Proration;
use App\Support\Terms;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;
use UnexpectedValueException;

class PublicController extends Controller
{
    public function __construct(private Billing $billing) {}

    public function home()
    {
        return view('public.home', ['title' => 'Escuela de patinaje', 'prices' => Price::matrix()]);
    }

    public function signupForm()
    {
        $today = today();

        return view('public.signup', [
            'title' => 'Inscripción',
            'prices' => Price::matrix(),
            'prorata' => Proration::summary($today),
            'me' => Auth::user(),
            'stripeJs' => false,
        ]);
    }

    public function signup(Request $request)
    {
        $me = Auth::user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => $me ? 'nullable' : 'required|email:filter|max:190',
            'phone' => 'required|string|max:30',
            'tax_id' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:190',
            'students' => 'required|array|min:1|max:6',
            'students.*.self' => 'nullable|boolean',
            'students.*.first_name' => 'required|string|max:80',
            'students.*.last_name' => 'required|string|max:120',
            'students.*.birthdate' => 'required|date|before:today|after:1920-01-01',
            'students.*.modality' => ['required', Rule::in(array_keys(config('school.modalities')))],
            'students.*.weekly' => 'required|integer|in:1,2',
            'students.*.period' => ['required', Rule::in(array_keys(config('school.periods')))],
            'students.*.health_notes' => 'nullable|string|max:500',
            'image_consent' => 'nullable|boolean',
            'terms' => 'accepted',
        ], [
            'terms.accepted' => 'Debes aceptar las condiciones de inscripción.',
            'students.*.birthdate.required' => 'Indica la fecha de nacimiento de cada alumno.',
        ], ['students.*.first_name' => 'nombre del alumno', 'students.*.last_name' => 'apellidos del alumno']);

        if (Terms::available() && ! Terms::wasOpened()) {
            return back()->withInput()->withErrors(['terms' => 'Abre y lee las condiciones de la escuela antes de aceptarlas.']);
        }
        $selfCount = collect($data['students'])->where('self', true)->count();
        if ($selfCount > 1) {
            return back()->withInput()->with('error', 'Solo un alumno puede ser «yo».');
        }
        foreach ($data['students'] as $s) {
            if (! empty($s['self']) && Carbon::parse($s['birthdate'])->age < config('school.adult_age')) {
                return back()->withInput()->with('error', 'Si eres menor de edad, la inscripción la tiene que hacer tu madre, padre o tutor legal.');
            }
        }

        if ($me) {
            $payer = $me;
        } else {
            $email = User::normalizeEmail($data['email']);
            if (User::where('email', $email)->exists()) {
                session(['next' => '/inscripcion']);

                return redirect('/entrar?email='.rawurlencode($email))
                    ->with('error', 'Ya tienes una cuenta con este email. Entra con el código que te enviamos y podrás añadir alumnos.');
            }
            $payer = new User(['email' => $email]);
        }

        $payment = DB::transaction(function () use ($payer, $data, $request) {
            $payer->fill(['name' => $data['name'], 'phone' => $data['phone'], 'tax_id' => $data['tax_id'] ?? null, 'address' => $data['address'] ?? null])->save();
            $students = [];
            foreach ($data['students'] as $s) {
                $student = Student::create([
                    'guardian_id' => $payer->id, 'is_self' => ! empty($s['self']),
                    'first_name' => $s['first_name'], 'last_name' => $s['last_name'], 'birthdate' => $s['birthdate'],
                    'email' => ! empty($s['self']) ? $payer->email : null, 'modality' => $s['modality'],
                    'health_notes' => $s['health_notes'] ?? null, 'image_consent' => $request->boolean('image_consent'),
                    'status' => 'pending_payment',
                ]);
                $this->billing->subscribe($student, (int) $s['weekly'], $s['period']);
                $students[] = $student;
            }

            Terms::accept($payer);

            return $this->billing->createSignupPayment($payer, $students, true);
        });

        return redirect('/pago/'.$payment->token);
    }

    /* ---------------- Página de pago ---------------- */

    private function paymentByToken(string $token): Payment
    {
        return Payment::where('token', $token)->with('items.student', 'user')->firstOrFail();
    }

    public function pay(string $token)
    {
        $payment = $this->paymentByToken($token);
        $this->billing->refreshProrata($payment);
        $payment = $this->billing->sync($payment->refresh()->load('items.student', 'user'));

        return view('public.pay', [
            'title' => $payment->status === 'paid' ? 'Pago completado' : 'Pago',
            'payment' => $payment, 'needsTerms' => $payment->isOpen() && Terms::pending($payment->user),
            'stripeJs' => $payment->isOpen() && Billing::stripeConfigured() && ! Terms::pending($payment->user),
        ]);
    }

    public function intent(string $token)
    {
        $payment = $this->paymentByToken($token);
        if (! $payment->isOpen()) {
            return response()->json(['error' => 'Este pago ya no está pendiente.'], 409);
        }
        if (Terms::pending($payment->user)) {
            return response()->json(['error' => 'Antes tienes que aceptar las condiciones de la escuela.'], 409);
        }
        if (! Billing::stripeConfigured()) {
            return response()->json(['error' => 'Los pagos con tarjeta aún no están configurados.'], 503);
        }
        try {
            $intent = $this->billing->intentFor($payment);
        } catch (Throwable $e) {
            Log::error('Stripe intent '.$payment->id.': '.$e->getMessage());

            return response()->json(['error' => 'No se pudo iniciar el pago. Inténtalo de nuevo.'], 502);
        }

        return response()->json([
            'clientSecret' => $intent->client_secret, 'publishableKey' => config('services.stripe.key'),
            'amount' => $payment->amount_cents, 'email' => $payment->user->email, 'name' => $payment->user->name,
            'returnUrl' => url('/pago/'.$payment->token),
        ]);
    }

    public function payStatus(string $token)
    {
        $payment = $this->billing->sync($this->paymentByToken($token));

        return response()->json(['status' => $payment->status]);
    }

    /* ---------------- Webhook de Stripe ---------------- */

    public function webhook(Request $request)
    {
        try {
            $event = Webhook::constructEvent($request->getContent(), (string) $request->header('Stripe-Signature'), (string) config('services.stripe.webhook_secret'));
        } catch (SignatureVerificationException|UnexpectedValueException $e) {
            return response('firma no válida', 400);
        }
        $object = $event->data->object;

        switch ($event->type) {
            case 'payment_intent.succeeded':
                $payment = Payment::where('stripe_payment_intent', $object->id)->first()
                    ?? Payment::find($object->metadata->payment_id ?? 0);
                if ($payment && $payment->isOpen()) {
                    $payment->update(['stripe_payment_intent' => $object->id]);
                    $this->billing->applyIntent($payment, $this->billing->stripe()->paymentIntents->retrieve($object->id, ['expand' => ['latest_charge']]));
                }
                break;

            case 'setup_intent.succeeded':
                $user = User::where('stripe_customer_id', $object->customer)->first();
                if ($user && is_string($object->payment_method)) {
                    $this->billing->rememberCard($user, $object->payment_method);
                }
                break;

            case 'charge.refunded':
                $payment = Payment::where('stripe_payment_intent', $object->payment_intent)->first();
                if ($payment && (int) $object->amount_refunded > (int) $payment->refunded_cents) {
                    // También cubre devoluciones hechas directamente en el panel de Stripe.
                    $payment->update([
                        'refunded_cents' => (int) $object->amount_refunded, 'refunded_at' => now(),
                        'status' => (int) $object->amount_refunded >= $payment->amount_cents ? 'refunded' : $payment->status,
                    ]);
                }
                break;
        }

        return response('ok');
    }
}
