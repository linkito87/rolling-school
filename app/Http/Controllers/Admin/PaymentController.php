<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Billing;
use App\Support\Xlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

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
            return Xlsx::download('pagos', ['number' => 'Recibo', 'created' => 'Creado', 'paid' => 'Pagado', 'name' => 'Titular', 'email' => 'Email',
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

        return back()->with($ok ? 'ok' : 'error', $ok ? 'Cobro realizado.' : 'El cobro ha fallado: '.$payment->refresh()->failure_message);
    }

    public function markPaid(Request $request, Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $this->billing->markPaid($payment, null, mb_substr((string) $request->input('method', 'efectivo'), 0, 30) ?: 'efectivo');

        return back()->with('ok', 'Pago marcado como cobrado.');
    }

    public function void(Payment $payment)
    {
        abort_unless($payment->isOpen(), 409);
        $payment->update(['status' => 'void']);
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

    public function refund(Payment $payment)
    {
        abort_unless($payment->status === 'paid', 409);
        if ($payment->stripe_payment_intent && Billing::stripeConfigured()) {
            try {
                $this->billing->stripe()->refunds->create(['payment_intent' => $payment->stripe_payment_intent],
                    ['idempotency_key' => 'refund-'.$payment->token]);
            } catch (Throwable $e) {
                Log::error('Devolución '.$payment->id.': '.$e->getMessage());

                return back()->with('error', 'Stripe no ha aceptado la devolución: '.$e->getMessage());
            }
        }
        $payment->update(['status' => 'refunded']);

        return back()->with('ok', 'Pago devuelto.');
    }

    public function receipt(Payment $payment)
    {
        abort_unless($payment->number, 404);

        return $this->billing->receiptPdf($payment)->stream('recibo-'.$payment->number.'.pdf');
    }
}
