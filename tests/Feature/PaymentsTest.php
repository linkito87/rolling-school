<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
    }

    private function signup(array $extra = []): Student
    {
        $this->actingAs($this->admin)->post('/admin/alumnos', $extra + [
            'email' => 'nuevo@example.com', 'name' => 'Padre Nuevo', 'first_name' => 'Hija', 'last_name' => 'Nueva',
            'birthdate' => '2016-01-01', 'modality' => 'linea', 'weekly' => 1, 'period' => 'mensual', 'enrollment' => '1',
        ])->assertRedirect();

        return Student::first();
    }

    public function test_cash_payment_keeps_real_date_and_receipt_is_optional(): void
    {
        $this->signup(['cobro' => 'enmano', 'method' => 'bizum', 'paid_on' => '2026-12-02']);
        $p = Payment::first();
        $this->assertSame('2026-12-02', $p->paid_at->toDateString());
        Mail::assertNotSent(Notice::class, fn ($m) => str_contains($m->heading, 'Inscripción completada'));

        $this->actingAs($this->admin)->post('/admin/alumnos', ['email' => 'otra@example.com', 'first_name' => 'B', 'last_name' => 'C', 'modality' => 'linea', 'weekly' => 1, 'period' => 'mensual',
            'cobro' => 'enmano', 'method' => 'efectivo', 'paid_on' => '2026-12-20'])->assertSessionHasErrors('paid_on');
    }

    public function test_cash_signup_with_manual_fees_leaves_next_fee_pending(): void
    {
        $s = $this->signup(['cobro' => 'enmano', 'method' => 'efectivo', 'manual' => '1']);
        $p = Payment::first();
        $this->assertSame('paid', $p->status);
        $this->assertSame('efectivo', $p->method);
        $this->assertSame($this->admin->id, $p->collected_by);
        $this->assertSame('manual', $s->subscription->billing_mode);
        $this->assertSame('trial', $s->refresh()->status);

        // Llega el día de cobro: se genera la cuota pero no se cobra; queda pendiente y se avisa.
        Carbon::setTestNow('2027-01-05 09:00:00');
        app(Billing::class)->runRenewals();
        $renewal = Payment::where('kind', 'renewal')->first();
        $this->assertSame('pending', $renewal->status);
        $this->assertSame(0, (int) $renewal->attempts);
        Mail::assertSent(Notice::class, fn ($m) => str_contains($m->heading, 'Cuota pendiente'));

        $this->actingAs($this->admin)->post('/admin/pagos/'.$renewal->id.'/pagado', ['method' => 'bizum'])->assertSessionHas('ok');
        $this->assertSame('paid', $renewal->refresh()->status);
        $this->actingAs($this->admin)->post('/admin/pagos/'.$renewal->id.'/pagado', ['method' => 'cheque'])->assertStatus(409);
    }

    public function test_failed_fee_can_be_left_pending_and_is_not_retried(): void
    {
        $s = $this->signup(['cobro' => 'enmano', 'method' => 'efectivo']); // tarjeta para las siguientes, pero no tiene tarjeta
        Carbon::setTestNow('2027-01-05 09:00:00');
        app(Billing::class)->runRenewals();
        $renewal = Payment::where('kind', 'renewal')->first();
        $this->assertSame('failed', $renewal->status);
        $this->actingAs($this->admin)->post('/admin/pagos/'.$renewal->id.'/pendiente')->assertSessionHas('ok');
        Carbon::setTestNow('2027-01-20 09:00:00');
        app(Billing::class)->runRenewals();
        $this->assertSame('pending', $renewal->refresh()->status);
        $this->assertSame(1, (int) $renewal->attempts);
    }

    public function test_refund_needs_confirmation_and_can_be_partial(): void
    {
        $this->signup(['cobro' => 'enmano', 'method' => 'efectivo']);
        $p = Payment::first();
        $total = $p->amount_cents;

        $this->actingAs($this->admin)->withSession(['confirmed_at' => time() - 3600])
            ->get('/admin/pagos/'.$p->id.'/devolver')->assertRedirect('/cuenta/confirmar');

        $this->actingAs($this->admin)->withSession(['confirmed_at' => time()]);
        $this->get('/admin/pagos/'.$p->id.'/devolver')->assertOk()->assertSee('Devolver pago');
        $this->post('/admin/pagos/'.$p->id.'/devolver', ['amount' => '10,00', 'reason' => 'Lesión en enero'])->assertSessionHas('ok');
        $p->refresh();
        $this->assertSame(1000, $p->refunded_cents);
        $this->assertSame('paid', $p->status);
        $this->assertSame('Devuelto en parte', $p->statusLabel());
        $this->post('/admin/pagos/'.$p->id.'/devolver', ['amount' => '9999', 'reason' => 'Demasiado'])->assertSessionHas('error');
        $this->post('/admin/pagos/'.$p->id.'/devolver', ['amount' => number_format(($total - 1000) / 100, 2, ',', ''), 'reason' => 'Resto'])->assertSessionHas('ok');
        $this->assertSame('refunded', $p->refresh()->status);
        $this->assertSame(2, AuditLog::where('action', 'payment.refund')->count());
        Mail::assertSent(Notice::class, fn ($m) => str_contains($m->heading, 'Te hemos devuelto'));
    }

    /** Stripe rechaza `payment_method_types` desde su versión 2026-09-30: los cobros se limitan a tarjeta con `allowed_payment_method_types`. */
    public function test_stripe_intents_do_not_send_the_retired_parameter(): void
    {
        foreach (['app/Services/Billing.php', 'app/Http/Controllers/MemberController.php'] as $file) {
            $src = file_get_contents(base_path($file));
            $this->assertStringNotContainsString("'payment_method_types'", $src, $file);
            $this->assertStringContainsString("'allowed_payment_method_types' => ['card']", $src, $file);
        }
    }
}
