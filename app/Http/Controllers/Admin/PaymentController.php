<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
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

        return view('admin.payments.index', ['title' => 'Pagos', 'payments' => $payments, 'sum' => $sum]);
    }

    public function show(Payment $payment)
    {
        $payment->load('items.student', 'user');

        return view('admin.payments.show', ['title' => 'Pago #'.$payment->id, 'payment' => $payment]);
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
