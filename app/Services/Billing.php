<?php

namespace App\Services;

use App\Mail\Notice;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\Price;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Support\Audit;
use App\Support\Terms;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Exception\CardException;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Throwable;

/**
 * Cobros: alta (matrícula + prorrata), cuotas del día 5, reintentos y recibos.
 * Stripe guarda la tarjeta del titular y los cobros recurrentes se hacen «off-session» con ella.
 */
class Billing
{
    public static function stripeConfigured(): bool
    {
        return (bool) config('services.stripe.key') && (bool) config('services.stripe.secret');
    }

    public function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /* ---------------- Alta ---------------- */

    /** Crea la suscripción (pendiente) de un alumno con la tarifa vigente. */
    public function subscribe(Student $student, int $weekly, string $period): Subscription
    {
        $price = Price::for($student->modality, $weekly, $period);
        abort_unless($price, 422, 'No hay tarifa para esa combinación.');

        return Subscription::updateOrCreate(['student_id' => $student->id], [
            'weekly' => $weekly, 'period' => $period, 'amount_cents' => $price->amount_cents, 'status' => 'incomplete',
        ]);
    }

    /**
     * Cobro de alta de uno o varios alumnos del mismo titular: matrícula (opcional) + parte proporcional del mes en curso.
     *
     * @param  Collection<int, Student>|Student[]  $students
     */
    public function createSignupPayment(User $payer, iterable $students, bool $withEnrollment, ?User $by = null): Payment
    {
        return DB::transaction(function () use ($payer, $students, $withEnrollment, $by) {
            $payment = Payment::create([
                'token' => bin2hex(random_bytes(16)), 'user_id' => $payer->id, 'kind' => 'signup',
                'amount_cents' => 0, 'status' => 'pending', 'created_by' => $by?->id,
            ]);
            foreach ($students as $student) {
                if ($withEnrollment && config('school.enrollment_fee_cents') > 0) {
                    $payment->items()->create([
                        'student_id' => $student->id, 'kind' => 'enrollment',
                        'description' => 'Matrícula · '.$student->first_name, 'amount_cents' => config('school.enrollment_fee_cents'),
                    ]);
                }
                $payment->items()->create(['student_id' => $student->id, 'kind' => 'prorata', 'description' => '', 'amount_cents' => 0]);
            }
            $this->refreshProrata($payment);

            return $payment;
        });
    }

    /** El cobro del alta que el alumno tiene todavía sin pagar, si lo hay. */
    public function openSignup(Student $student): ?Payment
    {
        return Payment::where('kind', 'signup')->whereIn('status', ['pending', 'failed'])
            ->whereHas('items', fn ($q) => $q->where('student_id', $student->id)->where('kind', 'prorata'))->latest('id')->first();
    }

    /** Pone al día el total de un cobro abierto después de tocar sus líneas o la suscripción. Devuelve el importe nuevo. */
    public function recalc(Payment $payment): int
    {
        $this->refreshProrata($payment);
        $payment->update(['amount_cents' => (int) $payment->items()->sum('amount_cents')]);
        $payment->unsetRelation('items');

        return $payment->amount_cents;
    }

    /** Cobro suelto a un alumno (una cuota atrasada, material, una salida): una sola línea con el concepto que se escriba. */
    public function createExtra(Student $student, string $concept, int $cents, ?User $by = null): Payment
    {
        return DB::transaction(function () use ($student, $concept, $cents, $by) {
            $payment = Payment::create([
                'token' => bin2hex(random_bytes(16)), 'user_id' => $student->guardian_id, 'kind' => 'manual',
                'amount_cents' => $cents, 'status' => 'pending', 'created_by' => $by?->id,
            ]);
            $payment->items()->create(['student_id' => $student->id, 'kind' => 'extra', 'description' => $concept.' · '.$student->first_name, 'amount_cents' => $cents]);

            return $payment;
        });
    }

    /** Recalcula la prorrata con la fecha de hoy (el titular puede pagar días después de que el admin cree el alta). */
    public function refreshProrata(Payment $payment): void
    {
        if ($payment->status !== 'pending' || $payment->kind !== 'signup') {
            return;
        }
        $today = today();
        foreach ($payment->items()->where('kind', 'prorata')->with('student.subscription')->get() as $item) {
            $sub = $item->student?->subscription;
            if (! $sub) {
                continue;
            }
            $discount = $sub->discount_id ? $sub->discount : null;
            $item->update([
                'amount_cents' => $discount ? $discount->applyToFirst($sub->baseCents(), $sub->months(), $today) : Proration::amount($sub->amount_cents, $sub->months(), $today),
                'description' => 'Cuota '.$item->student->first_name.' · '.Proration::label($today, $sub->months())
                    .($sub->discount_id && $sub->discount ? ' · '.$sub->discount->label() : ''),
                'period_start' => $today->toDateString(),
                'period_end' => Proration::blockEnd($today, $sub->months())->toDateString(),
            ]);
        }
        $payment->update(['amount_cents' => (int) $payment->items()->sum('amount_cents')]);
    }

    /* ---------------- Stripe ---------------- */

    public function ensureCustomer(User $user): string
    {
        if ($user->stripe_customer_id) {
            return $user->stripe_customer_id;
        }
        $customer = $this->stripe()->customers->create([
            'email' => $user->email, 'name' => $user->name, 'phone' => $user->phone,
            'metadata' => ['user_id' => $user->id],
        ]);
        $user->update(['stripe_customer_id' => $customer->id]);

        return $customer->id;
    }

    /** PaymentIntent para pagar en la web (guarda la tarjeta para los siguientes cobros). */
    public function intentFor(Payment $payment): PaymentIntent
    {
        $stripe = $this->stripe();
        if ($payment->stripe_payment_intent) {
            $intent = $stripe->paymentIntents->retrieve($payment->stripe_payment_intent);
            if (in_array($intent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
                if ($intent->amount !== $payment->amount_cents) {
                    $intent = $stripe->paymentIntents->update($intent->id, ['amount' => $payment->amount_cents]);
                }

                return $intent;
            }
            if ($intent->status === 'succeeded' || $intent->status === 'processing') {
                return $intent;
            }
        }
        $intent = $stripe->paymentIntents->create([
            'amount' => $payment->amount_cents,
            'currency' => 'eur',
            'customer' => $this->ensureCustomer($payment->user),
            'setup_future_usage' => 'off_session',
            // Solo tarjeta: es lo que se guarda para cobrar las cuotas. Stripe ya no admite `payment_method_types`.
            'allowed_payment_method_types' => ['card'],
            'description' => 'Rolling School · '.$payment->summary(),
            'receipt_email' => $payment->user->email,
            'metadata' => ['payment_id' => $payment->id],
        ]);
        $payment->update(['stripe_payment_intent' => $intent->id]);

        return $intent;
    }

    /** Comprueba en Stripe si el cobro ya está hecho (por si el webhook tarda). */
    public function sync(Payment $payment): Payment
    {
        if ($payment->isOpen() && $payment->stripe_payment_intent && static::stripeConfigured()) {
            try {
                $intent = $this->stripe()->paymentIntents->retrieve($payment->stripe_payment_intent, ['expand' => ['latest_charge']]);
                $this->applyIntent($payment, $intent);
            } catch (Throwable $e) {
                Log::warning('Stripe sync '.$payment->id.': '.$e->getMessage());
            }
        }

        return $payment->refresh();
    }

    public function applyIntent(Payment $payment, PaymentIntent $intent): void
    {
        if ($intent->status === 'succeeded' && $intent->amount_received >= $payment->amount_cents) {
            $card = $intent->latest_charge->payment_method_details->card ?? null;
            $this->markPaid($payment, is_string($intent->payment_method) ? $intent->payment_method : null,
                $card ? ($card->wallet->type ?? $card->brand) : 'tarjeta', $card);
        }
    }

    /** Cobro automático con la tarjeta guardada. */
    public function chargeOffSession(Payment $payment): bool
    {
        $user = $payment->user;
        $payment->update(['attempts' => $payment->attempts + 1, 'last_attempt_at' => now()]);
        if ($payment->amount_cents <= 0) {
            $this->markPaid($payment, null, 'sin cargo');

            return true;
        }
        if (! static::stripeConfigured() || ! $user->stripe_customer_id || ! $user->stripe_pm_id) {
            $this->markFailed($payment, 'No hay ninguna tarjeta guardada.');

            return false;
        }
        try {
            $intent = $this->stripe()->paymentIntents->create([
                'amount' => $payment->amount_cents, 'currency' => 'eur',
                'customer' => $user->stripe_customer_id, 'payment_method' => $user->stripe_pm_id,
                'off_session' => true, 'confirm' => true,
                'description' => 'Rolling School · '.$payment->summary(),
                'receipt_email' => $user->email,
                'metadata' => ['payment_id' => $payment->id, 'receipt' => (string) $payment->number],
                'expand' => ['latest_charge'],
            ], ['idempotency_key' => 'pay-'.$payment->id.'-'.$payment->attempts]);
            $payment->update(['stripe_payment_intent' => $intent->id]);
            if ($intent->status === 'succeeded') {
                $this->applyIntent($payment, $intent);

                return true;
            }
            $this->markFailed($payment, 'El banco pide confirmar el pago.');
        } catch (CardException $e) {
            $intentId = $e->getError()->payment_intent->id ?? null;
            if ($intentId) {
                $payment->update(['stripe_payment_intent' => $intentId]);
            }
            $this->markFailed($payment, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Cobro '.$payment->id.': '.$e->getMessage());
            $this->markFailed($payment, 'Error al contactar con el banco.');
        }

        return false;
    }

    /** Guarda la tarjeta como predeterminada del titular. */
    public function rememberCard(User $user, string $pmId, ?object $card = null): void
    {
        try {
            if (! $card && static::stripeConfigured()) {
                $card = $this->stripe()->paymentMethods->retrieve($pmId)->card;
            }
            if (static::stripeConfigured() && $user->stripe_customer_id) {
                $this->stripe()->customers->update($user->stripe_customer_id, ['invoice_settings' => ['default_payment_method' => $pmId]]);
            }
        } catch (Throwable $e) {
            Log::warning('Tarjeta '.$user->id.': '.$e->getMessage());
        }
        $user->update([
            'stripe_pm_id' => $pmId,
            'card_brand' => $card->brand ?? null,
            'card_last4' => $card->last4 ?? null,
            'card_exp' => isset($card->exp_month) ? sprintf('%02d/%d', $card->exp_month, $card->exp_year) : null,
        ]);
    }

    /* ---------------- Estados ---------------- */

    /** Marca el cobro como pagado y aplica sus efectos. Idempotente (webhook y retorno pueden llegar a la vez). */
    /** $paidAt: fecha real del pago (cobros en mano); $receipt: enviar o no el recibo por email. */
    public function markPaid(Payment $payment, ?string $pmId = null, ?string $method = null, ?object $card = null, ?User $collectedBy = null, ?Carbon $paidAt = null, bool $receipt = true): void
    {
        $when = $paidAt && ! $paidAt->isToday() ? $paidAt->copy()->setTime(12, 0) : now();
        $claimed = Payment::whereKey($payment->id)->whereIn('status', ['pending', 'failed'])
            ->update(['status' => 'paid', 'paid_at' => $when, 'method' => $method ? mb_substr($method, 0, 30) : null, 'failure_message' => null,
                'collected_by' => $collectedBy?->id]);
        if ($claimed !== 1) {
            return;
        }
        $payment->refresh();
        $payment->update(['number' => 'R'.$payment->paid_at->format('Y').'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)]);
        if ($pmId) {
            $this->rememberCard($payment->user, $pmId, $card);
        }

        foreach ($payment->items()->with('student.subscription')->get() as $item) {
            $student = $item->student;
            $sub = $student?->subscription;
            if (! $student || ! $sub) {
                continue;
            }
            if ($payment->kind === 'signup' && $item->kind === 'prorata') {
                if ($student->status === 'pending_payment') {
                    $student->update(['status' => $student->groups()->exists() ? 'active' : 'trial']);
                }
                $sub->update([
                    'status' => 'active',
                    'current_period_start' => $item->period_start, 'current_period_end' => $item->period_end,
                    'next_charge_on' => $this->chargeDateAfter($item->period_end ?? today()),
                ]);
                $this->consumeOnce($sub);
            } elseif ($item->kind === 'period' && $sub->status === 'past_due') {
                $sub->update(['status' => 'active']);
            }
        }
        if ($receipt) {
            $this->sendReceipt($payment);
        }
        if ($payment->kind === 'signup') {
            TeamNotifier::signupPaid($payment);
        }
    }

    public function markFailed(Payment $payment, string $message): void
    {
        $payment->update(['status' => 'failed', 'failure_message' => mb_substr($message, 0, 250)]);
        foreach ($payment->items()->where('kind', 'period')->with('student.subscription')->get() as $item) {
            $item->student?->subscription?->update(['status' => 'past_due']);
        }
        $this->notify($payment->user, $payment->kind === 'manual' ? 'No hemos podido cobrar tu pago' : 'No hemos podido cobrar tu cuota', [
            'Hemos intentado cobrar '.money($payment->amount_cents).' ('.$payment->summary().') y el banco lo ha rechazado: '.$message,
            $payment->kind === 'renewal' ? 'Puedes pagarlo ahora con otra tarjeta desde el enlace. Si no, lo volveremos a intentar en unos días.'
                : 'Puedes pagarlo ahora con otra tarjeta desde el enlace, o en la escuela (efectivo, Bizum o transferencia).',
        ], $payment->payUrl(), 'Pagar ahora');
        TeamNotifier::chargeFailed($payment, $message);
    }

    /** Día de cobro del mes siguiente al fin de periodo. */
    public function chargeDateAfter(Carbon $periodEnd): Carbon
    {
        return $periodEnd->copy()->addDay()->startOfMonth()->day(config('school.billing_day'));
    }

    /* ---------------- Cuotas del día 5 ---------------- */

    /** Genera y cobra las cuotas vencidas. Devuelve [cobrados, fallidos]. */
    public function runRenewals(?Carbon $today = null): array
    {
        $today ??= today();
        $ok = $ko = 0;

        // Bajas programadas: se cierran al llegar la fecha.
        Subscription::whereNotNull('ends_on')->whereDate('ends_on', '<', $today)->where('status', '!=', 'cancelled')
            ->with('student')->get()->each(fn (Subscription $s) => $this->cancel($s->student));

        // Pausas que terminan: vuelven a estar activas y se cobran en su día.
        Subscription::where('status', 'paused')->whereNotNull('paused_until')->whereDate('paused_until', '<=', $today)->whereHas('student')
            ->with('student')->get()->each(fn (Subscription $s) => $this->resume($s->student, true));

        // Descuentos con fecha de fin: la cuota vuelve a la tarifa.
        Subscription::whereNotNull('discount_id')->whereNotNull('discount_until')->whereDate('discount_until', '<', $today)->whereHas('student')
            ->with('student')->get()->each(function (Subscription $s) {
                $s->setDiscount(null);
                Audit::student($s->student, 'student.discount', 'Fin del descuento: vuelve a '.money($s->amount_cents));
            });

        $due = Subscription::whereIn('status', ['active'])->whereNotNull('next_charge_on')->whereHas('student')
            ->whereDate('next_charge_on', '<=', $today)->with('student')->get()
            ->filter(fn (Subscription $s) => $s->student && $s->student->status !== 'cancelled');

        foreach ($due->groupBy(fn ($s) => $s->student->guardian_id.'|'.($s->billing_mode === 'manual' ? 'manual' : 'card')) as $key => $subs) {
            [$guardianId, $mode] = explode('|', $key);
            $payment = DB::transaction(function () use ($guardianId, $subs) {
                $payment = Payment::create([
                    'token' => bin2hex(random_bytes(16)), 'user_id' => $guardianId, 'kind' => 'renewal',
                    'amount_cents' => 0, 'status' => 'pending',
                ]);
                foreach ($subs as $sub) {
                    $start = $sub->next_charge_on->copy()->startOfMonth();
                    if ($sub->ends_on && $sub->ends_on->lt($start)) {
                        continue;
                    }
                    // Cambio de forma de pago pedido para esta renovación: la primera cuota llega hasta el final de su bloque natural.
                    $change = $this->applyPlanChange($sub);
                    $end = $change['end'] ?? $start->copy()->addMonths($sub->months() - 1)->endOfMonth();
                    $amount = $change && $change['partial'] ? (int) round($sub->amount_cents * $change['partial'] / $sub->months()) : $sub->amount_cents;
                    $label = $start->isSameMonth($end) ? fmt_month($start) : fmt_month($start).' – '.fmt_month($end);
                    $payment->items()->create([
                        'student_id' => $sub->student_id, 'kind' => 'period', 'amount_cents' => $amount,
                        'description' => 'Cuota '.$sub->student->first_name.' · '.$label.($sub->discount_id && $sub->discount ? ' · '.$sub->discount->label() : ''),
                        'period_start' => $start->toDateString(), 'period_end' => $end->toDateString(),
                    ]);
                    $sub->update([
                        'current_period_start' => $start, 'current_period_end' => $end,
                        'next_charge_on' => $this->chargeDateAfter($end),
                    ]);
                    $this->consumeOnce($sub);
                }
                $payment->update(['amount_cents' => (int) $payment->items()->sum('amount_cents')]);

                return $payment;
            });
            if (! $payment->items()->exists()) {
                $payment->delete();

                continue;
            }
            if ($mode === 'manual') {
                // Cobro manual: la cuota queda pendiente para pagarla en la escuela (o con el enlace).
                $this->sendPaymentRequest($payment);

                continue;
            }
            $this->chargeOffSession($payment) ? $ok++ : $ko++;
        }

        // Reintentos de cobros fallidos
        $retry = Payment::where('status', 'failed')->where('kind', 'renewal')
            ->where('attempts', '<', config('school.max_attempts'))
            ->where('last_attempt_at', '<=', now()->subDays(config('school.retry_after_days')))->get();
        foreach ($retry as $payment) {
            $this->chargeOffSession($payment) ? $ok++ : $ko++;
        }

        return [$ok, $ko];
    }

    /* ---------------- Descuentos de una sola vez y cambio de forma de pago ---------------- */

    /** El descuento de una sola vez ya se ha usado en un cobro: la cuota vuelve a la tarifa. */
    private function consumeOnce(Subscription $sub): void
    {
        if (! $sub->hasOnceDiscount()) {
            return;
        }
        $label = $sub->discount->label();
        $sub->setDiscount(null);
        Audit::student($sub->student, 'student.discount', 'Usado '.$label.' (una sola vez): las siguientes cuotas son de '.money($sub->amount_cents));
    }

    /**
     * Cómo quedaría pasar a otra forma de pago en la siguiente renovación. La primera cuota cubre hasta el final
     * del bloque natural (trimestre o curso), así que puede ser de menos meses; después, la cuota entera.
     *
     * @return array{period:string, months:int, regular:int, first:int, start:Carbon, end:Carbon, partial:?int, on:Carbon}|null
     */
    public function planChange(Subscription $sub, string $period): ?array
    {
        $months = config('school.periods')[$period] ?? null;
        $regular = $months ? $sub->quote($period) : null;
        if ($regular === null || ! $sub->next_charge_on) {
            return null;
        }
        $start = $sub->next_charge_on->copy()->startOfMonth();
        $end = Proration::blockEnd($start, $months)->endOfMonth();
        $left = ($end->year - $start->year) * 12 + $end->month - $start->month + 1;

        return ['period' => $period, 'months' => $months, 'regular' => $regular, 'first' => (int) round($regular * $left / $months),
            'start' => $start, 'end' => $end, 'partial' => $left < $months ? $left : null, 'on' => $sub->next_charge_on->copy()];
    }

    /** La familia pide otra forma de pago para la siguiente renovación (o vuelve a la que tiene). */
    public function requestPlanChange(Student $student, string $period): void
    {
        $sub = $student->subscription;
        $sub->update(['next_period' => $period === $sub->period ? null : $period]);
        Audit::student($student, 'student.plan', $sub->next_period
            ? 'Pide pago '.mb_strtolower(period_label($period)).' desde el '.fmt_date($sub->next_charge_on)
            : 'Anula el cambio: sigue con pago '.mb_strtolower(period_label($sub->period)));
    }

    /** Aplica en la renovación el cambio pedido. Devuelve los datos del cambio, o null si no había. */
    private function applyPlanChange(Subscription $sub): ?array
    {
        $change = $sub->next_period && $sub->next_period !== $sub->period ? $this->planChange($sub, $sub->next_period) : null;
        if (! $change) {
            if ($sub->next_period) {
                $sub->update(['next_period' => null]);
            }

            return null;
        }
        $base = Price::for($sub->student->modality, (int) $sub->weekly, $change['period'])->amount_cents;
        $sub->update(['period' => $change['period'], 'next_period' => null]);
        $sub->discount_id && $sub->discount ? $sub->setDiscount($sub->discount, $sub->discount_until, $base) : $sub->update(['amount_cents' => $base]);
        Audit::student($sub->student, 'student.sub', 'Cambio de forma de pago: '.$sub->planLabel().' · '.money($sub->amount_cents));

        return $change;
    }

    /* ---------------- Devoluciones ---------------- */

    /**
     * Devuelve todo o parte de un pago. Si se pagó con Stripe, se reembolsa en la tarjeta;
     * si se cobró a mano, solo se registra (el dinero se devuelve en mano o por transferencia).
     *
     * @return array{0: bool, 1: string}
     */
    public function refund(Payment $payment, int $cents, string $reason, User $by): array
    {
        $payment->refresh();
        $left = $payment->amount_cents - $payment->refunded_cents;
        if ($payment->status !== 'paid' || $cents <= 0 || $cents > $left) {
            return [false, 'Importe no válido: como mucho se pueden devolver '.money(max(0, $left)).'.'];
        }
        $viaStripe = $payment->stripe_payment_intent && static::stripeConfigured() && ! in_array($payment->method, self::MANUAL_METHODS, true);
        if ($viaStripe) {
            try {
                $this->stripe()->refunds->create([
                    'payment_intent' => $payment->stripe_payment_intent, 'amount' => $cents, 'reason' => 'requested_by_customer',
                    'metadata' => ['payment_id' => $payment->id, 'motivo' => mb_substr($reason, 0, 400), 'por' => $by->email],
                ], ['idempotency_key' => 'refund-'.$payment->token.'-'.($payment->refunded_cents + $cents)]);
            } catch (Throwable $e) {
                Log::error('Devolución '.$payment->id.': '.$e->getMessage());

                return [false, 'Stripe no ha aceptado la devolución: '.$e->getMessage()];
            }
        }
        $total = $payment->refunded_cents + $cents;
        $payment->update([
            'refunded_cents' => $total, 'refunded_at' => now(), 'refund_reason' => mb_substr($reason, 0, 250),
            'refunded_by' => $by->id, 'status' => $total >= $payment->amount_cents ? 'refunded' : 'paid',
        ]);
        Audit::log('payment.refund', $payment->number ?: '#'.$payment->id, money($cents).' · '.$reason.($viaStripe ? ' · Stripe' : ' · a mano'));
        $this->notify($payment->user, 'Te hemos devuelto '.money($cents), [
            'Hemos devuelto '.money($cents).' del recibo '.$payment->number.' ('.$payment->summary().').',
            'Motivo: '.$reason,
            $viaStripe ? 'Lo verás en tu tarjeta en 5 a 10 días, según tu banco.' : 'Te lo devolvemos en la escuela o por transferencia.',
        ], url('/app/pagos'), 'Ver mis pagos');

        return [true, ($viaStripe ? 'Devolución hecha en la tarjeta: ' : 'Devolución registrada: ').money($cents).'.'];
    }

    public const MANUAL_METHODS = ['efectivo', 'transferencia', 'bizum', 'datáfono'];

    /* ---------------- Bajas ---------------- */

    public function cancel(Student $student, ?string $reason = null, ?string $note = null): void
    {
        Discount::releaseFor($student); // quien no llegó a pagar deja libre el uso de su código
        $student->update(['status' => 'cancelled', 'cancelled_on' => today(),
            'cancel_reason' => $reason ?? $student->cancel_reason, 'cancel_note' => $note ?? $student->cancel_note]);
        $student->subscription?->update(['status' => 'cancelled', 'next_charge_on' => null, 'paused_until' => null]);
        $student->groups()->detach();
        Audit::student($student, 'student.cancel', $student->leaveReason());
    }

    /**
     * Baja al terminar lo que ya está pagado: sigue viniendo hasta ese día y no se cobra ninguna cuota más.
     * Si no le queda nada pagado, la baja es inmediata. Devuelve el último día de clase, o null si ya está de baja.
     */
    public function scheduleLeave(Student $student, ?string $reason = null, ?string $note = null, ?string $by = null): ?Carbon
    {
        $sub = $student->subscription;
        $end = $sub?->current_period_end;
        if (! $end || $end->lt(today())) {
            $this->cancel($student, $reason, $note);

            return null;
        }
        $sub->update(['ends_on' => $end, 'next_charge_on' => null, 'next_period' => null]);
        $student->update(['cancel_reason' => $reason, 'cancel_note' => $note]);
        Audit::student($student, 'student.leave', implode(' · ', array_filter(['El '.fmt_date($end), $student->leaveReason(), $by])));

        return $end;
    }

    /** Anula una baja programada: vuelve a cobrarse la cuota en su día. */
    public function undoLeave(Student $student, ?string $by = null): void
    {
        $sub = $student->subscription;
        $sub->update(['ends_on' => null, 'next_charge_on' => $this->chargeDateAfter($sub->current_period_end ?? today())]);
        $student->update(['cancel_reason' => null, 'cancel_note' => null]);
        Audit::student($student, 'student.stay', implode(' · ', array_filter(['Próximo cobro el '.fmt_date($sub->next_charge_on), $by])));
    }

    /* ---------------- Pausas ---------------- */

    /** Deja la cuota en pausa hasta el mes indicado: no se cobra y conserva su plaza. */
    public function pause(Student $student, Carbon $returnMonth, ?string $reason = null): void
    {
        $from = $returnMonth->copy()->startOfMonth();
        $student->subscription->update([
            'status' => 'paused', 'paused_until' => $from, 'pause_reason' => $reason ? mb_substr($reason, 0, 190) : null,
            'next_charge_on' => $from->copy()->day(config('school.billing_day')),
        ]);
        Audit::student($student, 'student.pause', 'Hasta '.fmt_month($from).($reason ? ' · '.$reason : ''));
    }

    public function resume(Student $student, bool $auto = false): void
    {
        $sub = $student->subscription;
        $next = $auto && $sub->next_charge_on ? $sub->next_charge_on : Alerts::nextBillingDay();
        $sub->update(['status' => 'active', 'paused_until' => null, 'pause_reason' => null, 'next_charge_on' => $next]);
        Audit::student($student, 'student.resume', $auto ? 'Fin de la pausa' : null);
    }

    /* ---------------- Recibos y avisos ---------------- */

    public function receiptPdf(Payment $payment)
    {
        $payment->loadMissing('items.student', 'user');

        return Pdf::loadView('pdf.receipt', ['payment' => $payment, 'biz' => config('school.business')])->setPaper('a4');
    }

    public function sendReceipt(Payment $payment): void
    {
        $lines = ['Hemos recibido tu pago de '.money($payment->amount_cents).'. Te adjuntamos el recibo '.$payment->number.'.'];
        if ($payment->kind === 'signup') {
            $lines[] = 'Bienvenido/a a Rolling School. El siguiente paso es la clase de prueba: en breve te avisaremos de la fecha y la hora, y después te asignaremos tu grupo según el nivel.';
        }
        $pdf = null;
        try {
            $pdf = $this->receiptPdf($payment)->output();
        } catch (Throwable $e) {
            Log::warning('PDF recibo '.$payment->id.': '.$e->getMessage());
        }
        $this->notify($payment->user, $payment->kind === 'signup' ? '¡Inscripción completada!' : 'Pago recibido', $lines,
            url('/app'), 'Abrir mi app', $pdf ? ['recibo-'.$payment->number.'.pdf' => $pdf] : []);
    }

    /** Envía el enlace de pago al titular (altas creadas por el admin o cobros pendientes). */
    public function sendPaymentRequest(Payment $payment): void
    {
        $payment->loadMissing('items');
        if ($payment->kind === 'manual') {
            $this->notify($payment->user, 'Tienes un pago pendiente: '.money($payment->amount_cents), [
                'La escuela te ha pasado un cobro de '.money($payment->amount_cents).' por: '.$payment->summary().'.',
                'Puedes pagarlo con tarjeta desde el enlace o en la escuela (efectivo, Bizum o transferencia).',
            ], $payment->payUrl(), 'Pagar con tarjeta');

            return;
        }
        if ($payment->kind !== 'signup') {
            $this->notify($payment->user, 'Cuota pendiente: '.money($payment->amount_cents), [
                'Tienes pendiente el pago de '.money($payment->amount_cents).' ('.$payment->summary().').',
                'Puedes pagarlo en la escuela (efectivo o transferencia) o con tarjeta desde el enlace.',
            ], $payment->payUrl(), 'Pagar con tarjeta');

            return;
        }
        $this->notify($payment->user, 'Completa tu inscripción en Rolling School', [
            'Hemos preparado tu inscripción. Para terminar, solo falta que añadas tu tarjeta y pagues el importe inicial de '.money($payment->amount_cents).'.',
            'Incluye: '.$payment->summary().'.',
            'Las siguientes cuotas se cobrarán automáticamente el día '.config('school.billing_day').' de cada mes en esa tarjeta.',
            ...(Terms::pending($payment->user) ? ['Antes de pagar tendrás que leer y aceptar las condiciones de la escuela.'] : []),
        ], $payment->payUrl(), 'Pagar y completar');
    }

    public function notify(User $user, string $title, array $lines, ?string $url = null, ?string $cta = null, array $attachments = []): void
    {
        try {
            Mail::to($user->email)->send(new Notice($title, $lines, $url, $cta, $attachments));
        } catch (Throwable $e) {
            Log::error('Email a '.$user->email.' ('.$title.'): '.$e->getMessage());
        }
    }
}
