<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Student;
use App\Services\Billing;
use App\Support\Audit;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(private Billing $billing) {}

    public function index(Request $request)
    {
        $payments = Payment::with('user', 'items')
            ->when($request->query('estado'), fn ($q, $v) => $q->where('status', $v))
            ->when($request->query('tipo'), fn ($q, $v) => $q->where('kind', $v))
            ->when($request->query('mes'), fn ($q, $v) => preg_match('/^\d{4}-\d{2}$/', $v)
                ? $q->whereBetween('created_at', [now()->parse($v.'-01')->startOfMonth(), now()->parse($v.'-01')->endOfMonth()]) : $q)
            ->when(trim((string) $request->query('q')), fn ($q, $v) => $q->where(fn ($w) => $w->where('number', 'like', "%$v%")
                ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%$v%")->orWhere('name', 'like', "%$v%"))))
            ->latest('id');
        if ($request->query('export') === 'xlsx') {
            return Xlsx::download('pagos', ['number' => 'Recibo', 'created' => 'Creado', 'paid' => 'Pagado', 'name' => 'Cuenta', 'email' => 'Email',
                'tax_id' => 'NIF', 'concept' => 'Concepto', 'kind' => 'Tipo', 'status' => 'Estado', 'method' => 'Método', 'error' => 'Motivo',
                'amount_eur' => 'Importe'], $payments->get()->map(fn (Payment $p) => [
                    'number' => $p->number, 'created' => $p->created_at, 'paid' => $p->paid_at, 'name' => $p->user->displayName(),
                    'email' => $p->user->email, 'tax_id' => $p->user->tax_id, 'concept' => $p->summary(), 'kind' => Payment::KINDS[$p->kind] ?? $p->kind,
                    'status' => $p->statusLabel(), 'method' => $p->method, 'error' => $p->status === 'failed' ? $p->failure_message : null,
                    'amount_eur' => $p->amount_cents / 100,
                ]));
        }
        $payments = $payments->paginate(50)->withQueryString();
        $sum = (clone $payments->getCollection())->where('status', 'paid')->sum('amount_cents');

        return view('admin.payments.index', ['title' => 'Pagos', 'payments' => $payments, 'sum' => $sum,
            // Para «Nuevo cobro»: primero quien está en alta; las bajas también (se les puede cobrar algo que quedó pendiente).
            'students' => Student::with('guardian')->whereHas('guardian')->orderByRaw("status = 'cancelled'")->orderBy('first_name')->orderBy('last_name')->get(),
        ]);
    }

    public function show(Payment $payment)
    {
        $payment->load('items.student', 'user');

        return view('admin.payments.show', ['title' => 'Pago #'.$payment->id, 'payment' => $payment]);
    }

    /**
     * Cobro extra a un alumno, creado a mano: una cuota atrasada, material, una salida… Se elige cómo se cobra:
     * con enlace por email, ahora en la tarjeta guardada, o se deja pendiente para cobrarlo en mano.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'student_id' => 'required|integer|exists:students,id', 'concept' => 'required|string|min:2|max:120',
            'amount' => ['required', 'regex:/^\d+([.,]\d{1,2})?$/'], 'how' => 'required|in:link,card,wait',
        ], ['student_id.required' => 'Elige a qué alumno se le cobra.', 'concept.required' => 'Escribe el concepto: es lo que verá la familia en el recibo.',
            'amount.required' => 'Indica el importe.', 'amount.regex' => 'El importe tiene que ser un número, por ejemplo 15 o 12,50.', 'how.required' => 'Elige cómo se cobra.']);
        $cents = (int) round((float) str_replace(',', '.', $data['amount']) * 100);
        if ($cents < 50 || $cents > 500000) {
            return back()->withInput()->with('error', 'El importe tiene que estar entre 0,50 € y 5.000 €.');
        }
        $student = Student::with('guardian')->findOrFail($data['student_id']);
        $account = $student->guardian;
        if ($data['how'] === 'card' && ! $account->hasCard()) {
            return back()->withInput()->with('error', 'Esta cuenta no tiene tarjeta guardada. Envíale el enlace de pago o déjalo pendiente para cobrarlo en mano.');
        }
        $payment = $this->billing->createExtra($student, trim($data['concept']), $cents, $request->user());
        $what = money($cents).' · '.$payment->summary();
        Audit::log('payment.new', '#'.$payment->id, $what.' · '.['link' => 'enlace por email', 'card' => 'tarjeta guardada', 'wait' => 'pendiente, sin avisar'][$data['how']]);
        Audit::student($student, 'payment.new', $what);
        $to = redirect('/admin/pagos/'.$payment->id);
        if ($data['how'] === 'link') {
            $this->billing->sendPaymentRequest($payment);

            return $to->with('ok', 'Cobro de '.money($cents).' creado. Le hemos enviado el enlace de pago a '.$account->email.'; queda pendiente hasta que pague.');
        }
        if ($data['how'] === 'card') {
            $ok = $this->billing->chargeOffSession($payment);
            Audit::log('payment.charge', '#'.$payment->id, money($cents).($ok ? ' · cobrado' : ' · rechazado'));

            return $to->with($ok ? 'ok' : 'error', $ok ? 'Cobrado '.money($cents).' en su tarjeta '.$account->cardLabel().'. Le hemos enviado el recibo a '.$account->email.'.'
                : 'El banco ha rechazado el cobro: '.$payment->refresh()->failure_message.' Le hemos avisado por email con el enlace para pagar con otra tarjeta. El cobro sigue abierto aquí.');
        }

        return $to->with('ok', 'Cobro de '.money($cents).' creado y pendiente de pago. No se ha enviado ningún email: cuando te pague, usa «Registrar pago en mano», o envíale el enlace desde aquí.');
    }

    /** Añade una línea a un cobro pendiente: la matrícula de un alumno del alta o un concepto con su importe. */
    public function addItem(Request $request, Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $data = $request->validate([
            'kind' => 'required|in:enrollment,extra', 'student_id' => 'nullable|integer',
            'concept' => 'required_if:kind,extra|nullable|string|min:2|max:120', 'amount' => ['required_if:kind,extra', 'nullable', 'regex:/^\d+([.,]\d{1,2})?$/'],
        ], ['concept.required_if' => 'Escribe el concepto.', 'amount.required_if' => 'Indica el importe.', 'amount.regex' => 'El importe tiene que ser un número, por ejemplo 15 o 12,50.']);
        $student = ! empty($data['student_id']) ? $payment->user->students()->withTrashed()->find($data['student_id']) : null;
        $was = $payment->amount_cents;
        if ($data['kind'] === 'enrollment') {
            $fee = (int) config('school.enrollment_fee_cents');
            $inSignup = $student && $payment->items()->where('student_id', $student->id)->where('kind', 'prorata')->exists();
            if (! $inSignup || $fee <= 0 || $payment->items()->where('student_id', $student->id)->where('kind', 'enrollment')->exists()) {
                return back()->with('error', 'La matrícula solo se puede añadir, una vez, al alumno de un alta pendiente de pago.');
            }
            $item = $payment->items()->create(['student_id' => $student->id, 'kind' => 'enrollment', 'description' => 'Matrícula · '.$student->first_name, 'amount_cents' => $fee]);
        } else {
            $cents = (int) round((float) str_replace(',', '.', $data['amount']) * 100);
            if ($cents < 1 || $cents > 500000) {
                return back()->withInput()->with('error', 'El importe tiene que ser mayor que cero.');
            }
            $item = $payment->items()->create(['student_id' => $student?->id, 'kind' => 'extra', 'description' => trim($data['concept']).($student ? ' · '.$student->first_name : ''), 'amount_cents' => $cents]);
        }

        return $this->edited($payment, $was, 'Añade «'.$item->description.'» ('.money($item->amount_cents).')', $item->student);
    }

    /** Quita de un cobro pendiente la matrícula o un concepto añadido a mano. La cuota no se quita: sale de la suscripción. */
    public function removeItem(Payment $payment, PaymentItem $item)
    {
        abort_unless($payment->isOpen() && (int) $item->payment_id === (int) $payment->id, 409);
        if (! $item->removable()) {
            return back()->with('error', 'La cuota no se quita a mano: sale de la suscripción del alumno. Cámbiala en su ficha o anula el cobro entero.');
        }
        if ($payment->items()->count() < 2) {
            return back()->with('error', 'Es lo único que hay en este cobro: si no hay que cobrarlo, anula el cobro.');
        }
        $was = $payment->amount_cents;
        $student = $item->student;
        $label = 'Quita «'.$item->description.'» ('.money($item->amount_cents).')';
        $item->delete();

        return $this->edited($payment, $was, $label, $student);
    }

    /** Tras tocar las líneas: total al día, apunte en Actividad y en el historial del alumno, y un mensaje que dice cómo queda. */
    private function edited(Payment $payment, int $was, string $what, ?Student $student)
    {
        $now = $this->billing->recalc($payment);
        Audit::log('payment.edit', '#'.$payment->id, $what.' · de '.money($was).' a '.money($now));
        if ($student) {
            Audit::student($student, 'payment.edit', $what.' · el cobro queda en '.money($now));
        }

        return back()->with('ok', $what.'. El cobro pasa de '.money($was).' a '.money($now).'. No se ha enviado ningún email: el enlace de pago que ya tenga la familia sigue valiendo y cobrará el importe nuevo.');
    }

    public function charge(Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $ok = $this->billing->chargeOffSession($payment);
        Audit::log('payment.charge', '#'.$payment->id, money($payment->amount_cents).($ok ? ' · cobrado' : ' · rechazado'));

        return back()->with($ok ? 'ok' : 'error', $ok ? 'Cobro realizado.' : 'El cobro ha fallado: '.$payment->refresh()->failure_message);
    }

    public function markPaid(Request $request, Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $data = $request->validate([
            'method' => ['required', Rule::in(Billing::MANUAL_METHODS)],
            'paid_on' => 'nullable|date|before_or_equal:today|after:'.today()->subYear()->toDateString(),
            'receipt' => 'nullable|boolean',
        ], ['paid_on.before_or_equal' => 'La fecha de pago no puede ser futura.']);
        $method = $data['method'];
        $receipt = $request->boolean('receipt');
        $this->billing->markPaid($payment, null, $method, null, $request->user(), isset($data['paid_on']) ? Carbon::parse($data['paid_on']) : null, $receipt);
        Audit::log('payment.cash', $payment->refresh()->number ?: '#'.$payment->id, money($payment->amount_cents).' · '.$method.' · '.fmt_date($payment->paid_at));

        return back()->with('ok', 'Cobrado en '.$method.' el '.fmt_date($payment->paid_at).'. Recibo '.$payment->number.($receipt ? ' enviado a '.$payment->user->email.'.' : ' (no se ha enviado por email).'));
    }

    /** Un cobro rechazado deja de reintentarse y queda pendiente de pago (p. ej. pagará en la escuela). */
    public function hold(Payment $payment)
    {
        abort_unless($payment->status === 'failed', 409);
        $payment->update(['status' => 'pending']);
        Audit::log('payment.hold', $payment->number ?: '#'.$payment->id, money($payment->amount_cents));

        return back()->with('ok', 'El cobro queda pendiente de pago y ya no se reintentará con la tarjeta.');
    }

    public function void(Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $payment->update(['status' => 'void']);
        Audit::log('payment.void', '#'.$payment->id, money($payment->amount_cents));
        foreach ($payment->items()->where('kind', 'period')->with('student.subscription')->get() as $item) {
            if ($item->student?->subscription?->status === 'past_due') {
                $item->student->subscription->update(['status' => 'active']);
            }
        }

        return back()->with('ok', 'Pago anulado.');
    }

    public function resend(Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $this->billing->sendPaymentRequest($payment);

        return back()->with('ok', 'Enlace de pago enviado a '.$payment->user->email.'.');
    }

    public function refundForm(Payment $payment)
    {
        abort_unless($payment->refundable() > 0, 409);
        $payment->load('items', 'user');

        return view('admin.payments.refund', ['title' => 'Devolver pago', 'payment' => $payment]);
    }

    public function refund(Request $request, Payment $payment)
    {
        $data = $request->validate(['amount' => ['required', 'regex:/^\d+([.,]\d{1,2})?$/'], 'reason' => 'required|string|min:4|max:250']);
        $cents = (int) round((float) str_replace(',', '.', $data['amount']) * 100);
        [$ok, $msg] = $this->billing->refund($payment, $cents, trim($data['reason']), $request->user());
        if (! $ok) {
            return back()->withInput()->with('error', $msg);
        }

        return redirect('/admin/pagos/'.$payment->id)->with('ok', $msg);
    }

    public function receipt(Payment $payment)
    {
        abort_unless($payment->number, 404);

        return $this->billing->receiptPdf($payment)->stream('recibo-'.$payment->number.'.pdf');
    }
}
