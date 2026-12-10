<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\Price;
use App\Models\Student;
use App\Models\User;
use App\Services\Proration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** La cuota sale sola de Tarifas, el cobro de un alta sin pagar se puede cambiar y se pueden pedir cobros aparte de la cuota. */
class ChargesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $fee;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->fee = (int) config('school.enrollment_fee_cents');
    }

    /** Alta desde el admin con matrícula, pendiente de pago con tarjeta. */
    private function signup(array $extra = []): Student
    {
        $this->actingAs($this->admin)->post('/admin/alumnos', $extra + [
            'email' => 'nuevo@example.com', 'name' => 'Padre Nuevo', 'first_name' => 'Hija', 'last_name' => 'Nueva',
            'birthdate' => '2016-01-01', 'modality' => 'linea', 'weekly' => 1, 'period' => 'mensual', 'enrollment' => '1',
        ])->assertRedirect();

        return Student::first();
    }

    private function form(array $extra = []): array
    {
        return $extra + ['weekly' => 1, 'period' => 'mensual', 'status' => 'incomplete', 'billing_mode' => 'auto'];
    }

    public function test_fee_comes_from_the_price_list_and_the_unpaid_signup_follows_it(): void
    {
        $s = $this->signup();
        $sub = $s->subscription;
        $p = Payment::first();
        $one = Price::for('linea', 1, 'mensual')->amount_cents;
        $two = Price::for('linea', 2, 'mensual')->amount_cents;
        $this->assertSame('pending', $p->status);
        $this->assertSame($this->fee + Proration::amount($one, 1, today()), $p->amount_cents);
        $form = $this->form(['status' => $sub->status, 'billing_mode' => $sub->billing_mode]);

        // La ficha no deja escribir el precio y avisa de que el alta sigue pendiente.
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$s->id.'?tab=pagos')->assertOk()
            ->assertDontSee('Tarifa (€)')->assertSee('El alta sigue pendiente de pago')->assertSee('Editar el cobro del alta')->assertSee('Nuevo cobro');

        // Un importe escrito a mano no cuenta: con dos clases manda la tarifa de dos clases, y el cobro del alta se pone al día.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$s->id.'/suscripcion', ['weekly' => 2, 'amount' => '1.00'] + $form)
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'El cobro del alta') && str_contains($m, 'sigue valiendo') && str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame($two, $sub->refresh()->amount_cents);
        $this->assertSame($this->fee + Proration::amount($two, 1, today()), $p->refresh()->amount_cents);
        $this->assertSame($p->amount_cents, (int) $p->items()->sum('amount_cents'));

        // Sin tarifa para esa combinación no se cambia nada.
        Price::where(['modality' => 'linea', 'weekly' => 2, 'period' => 'anual'])->delete();
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$s->id.'/suscripcion', ['weekly' => 2, 'period' => 'anual'] + $form)
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'No hay tarifa'));
        $this->assertSame('mensual', $sub->refresh()->period);
        Mail::assertNotSent(Notice::class, fn ($m) => str_contains($m->heading, 'pendiente'));
    }

    public function test_a_price_change_reaches_a_student_only_when_asked_or_when_the_modality_changes(): void
    {
        $s = $this->signup(['cobro' => 'enmano', 'method' => 'efectivo']);
        $sub = $s->subscription;
        $form = $this->form(['status' => $sub->status, 'billing_mode' => $sub->billing_mode, 'next_charge_on' => $sub->next_charge_on?->toDateString()]);
        $old = $sub->amount_cents;
        Price::where(['modality' => 'linea', 'weekly' => 1, 'period' => 'mensual'])->update(['amount_cents' => $old + 500]);

        // Guardar sin más conserva la cuota con la que entró; la ficha ofrece pasarla a la de ahora.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$s->id.'/suscripcion', $form)->assertSessionHas('ok');
        $this->assertSame($old, $sub->refresh()->amount_cents);
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$s->id.'?tab=pagos')->assertOk()->assertSee('Pasar a la tarifa de ahora');

        $this->actingAs($this->admin)->post('/admin/alumnos/'.$s->id.'/suscripcion', ['reprice' => '1'] + $form)->assertSessionHas('ok');
        $this->assertSame($old + 500, $sub->refresh()->amount_cents);
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$s->id.'?tab=pagos')->assertOk()->assertDontSee('Pasar a la tarifa de ahora');

        // Otra modalidad con otra tarifa: la cuota cambia sola al guardar los datos.
        Price::where(['modality' => 'clasico', 'weekly' => 1, 'period' => 'mensual'])->update(['amount_cents' => 6100]);
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$s->id, ['first_name' => 'Hija', 'last_name' => 'Nueva', 'modality' => 'clasico'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'su cuota pasa a 61 €'));
        $this->assertSame(6100, $sub->refresh()->amount_cents);
        $this->assertTrue(AuditLog::where('action', 'student.sub')->where('student_id', $s->id)->where('details', 'like', 'Cambia de modalidad%')->exists());
    }

    public function test_enrollment_fee_and_extra_lines_can_be_changed_while_the_charge_is_unpaid(): void
    {
        $s = $this->signup();
        $p = Payment::first();
        $total = $p->amount_cents;
        $fee = $p->items()->where('kind', 'enrollment')->first();
        $quota = $p->items()->where('kind', 'prorata')->first();
        $this->actingAs($this->admin)->get('/admin/pagos/'.$p->id)->assertOk()->assertSee('Qué se cobra')->assertSee('Quitar del cobro')->assertSee('Añadir concepto')->assertSee('Cambiar cuota');

        // La cuota no se quita a mano.
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas/'.$quota->id.'/quitar')->assertSessionHas('error');
        $this->assertSame($total, $p->refresh()->amount_cents);

        // Quitar la matrícula: baja el importe, no se avisa a nadie y queda apuntado.
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas/'.$fee->id.'/quitar')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Matrícula') && str_contains($m, 'No se ha enviado ningún email') && str_contains($m, 'sigue valiendo'));
        $this->assertSame($total - $this->fee, $p->refresh()->amount_cents);
        $this->assertSame(1, $p->items()->count());
        $this->assertSame(1, AuditLog::where('action', 'payment.edit')->where('student_id', $s->id)->count());
        // Ya es lo único que queda: para no cobrarlo se anula el cobro.
        $this->actingAs($this->admin)->get('/admin/pagos/'.$p->id)->assertOk()->assertDontSee('Quitar del cobro')->assertSee('Añadir matrícula');
        // La familia ve el importe nuevo con el mismo enlace.
        $this->get('/pago/'.$p->token)->assertOk()->assertDontSee('Matrícula')->assertSee(money($total - $this->fee));

        // Se puede volver a añadir, una sola vez.
        $add = ['kind' => 'enrollment', 'student_id' => $s->id];
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas', $add)->assertSessionHas('ok');
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas', $add)->assertSessionHas('error');
        $this->assertSame($total, $p->refresh()->amount_cents);

        // Un concepto con su importe, que también se puede quitar.
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas', ['kind' => 'extra', 'student_id' => $s->id, 'concept' => 'Camiseta', 'amount' => '12,50'])->assertSessionHas('ok');
        $this->assertSame($total + 1250, $p->refresh()->amount_cents);
        $line = $p->items()->where('kind', 'extra')->first();
        $this->assertSame('Camiseta · Hija', $line->description);
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas/'.$line->id.'/quitar')->assertSessionHas('ok');
        $this->assertSame($total, $p->refresh()->amount_cents);

        // Cobrado ya no se toca.
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/pagado', ['method' => 'bizum'])->assertSessionHas('ok');
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas/'.$fee->id.'/quitar')->assertStatus(404);
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas', ['kind' => 'extra', 'concept' => 'Otra cosa', 'amount' => '5'])->assertStatus(409);
        $this->actingAs($this->admin)->get('/admin/pagos/'.$p->id)->assertOk()->assertDontSee('Añadir concepto');
    }

    public function test_extra_charges_are_created_by_hand_and_collected_three_ways(): void
    {
        $s = $this->signup(['cobro' => 'enmano', 'method' => 'efectivo']);
        $status = $s->refresh()->status;
        $new = ['student_id' => $s->id, 'concept' => 'Cuota de noviembre', 'amount' => '45'];

        // Con enlace: queda pendiente y la familia recibe el email con el botón de pago.
        $this->actingAs($this->admin)->post('/admin/pagos', $new + ['how' => 'link'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'enlace de pago a nuevo@example.com'));
        $p = Payment::where('kind', 'manual')->first();
        $this->assertSame(['pending', 4500, 'Cuota de noviembre · Hija'], [$p->status, $p->amount_cents, $p->summary()]);
        $this->assertSame('extra', $p->items()->first()->kind);
        Mail::assertSent(Notice::class, fn ($m) => str_contains($m->heading, 'Tienes un pago pendiente: 45 €'));
        $this->assertTrue(AuditLog::where('action', 'payment.new')->where('student_id', $s->id)->exists());
        $this->get('/pago/'.$p->token)->assertOk()->assertSee('Tienes un pago pendiente')->assertSee('Qué vas a pagar')->assertSee('Cuota de noviembre')->assertSee('Cuenta de Padre Nuevo');
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$s->id.'?tab=pagos')->assertOk()->assertSee('Cuota de noviembre · Hija')->assertSee('Extra');
        $this->actingAs($this->admin)->get('/admin/pagos?tipo=manual')->assertOk()->assertSee('Cuota de noviembre · Hija')->assertSee('Nuevo cobro');

        // Pendiente, sin avisar: no sale ningún email y se registra en mano cuando paga.
        $sent = Mail::sent(Notice::class)->count();
        $this->actingAs($this->admin)->post('/admin/pagos', ['concept' => 'Casco', 'amount' => '12,50', 'how' => 'wait'] + $new)
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame($sent, Mail::sent(Notice::class)->count());
        $wait = Payment::where('kind', 'manual')->latest('id')->first();
        $this->assertSame(1250, $wait->amount_cents);
        $this->actingAs($this->admin)->post('/admin/pagos/'.$wait->id.'/pagado', ['method' => 'bizum'])->assertSessionHas('ok');
        $this->assertSame('paid', $wait->refresh()->status);
        $this->assertNotNull($wait->number);
        // Cobrar un extra no cambia ni el estado del alumno ni su cuota.
        $this->assertSame($status, $s->refresh()->status);

        // En tarjeta solo si la cuenta tiene una guardada; y el importe tiene que tener sentido.
        $count = Payment::count();
        $this->actingAs($this->admin)->post('/admin/pagos', $new + ['how' => 'card'])->assertSessionHas('error', fn ($m) => str_contains($m, 'no tiene tarjeta guardada'));
        $this->actingAs($this->admin)->post('/admin/pagos', ['amount' => '0,10', 'how' => 'wait'] + $new)->assertSessionHas('error');
        $this->actingAs($this->admin)->post('/admin/pagos', ['amount' => 'veinte', 'how' => 'wait'] + $new)->assertSessionHasErrors('amount');
        $this->assertSame($count, Payment::count());

        // Lo único que tiene un cobro extra no se quita: se anula el cobro.
        $this->actingAs($this->admin)->post('/admin/pagos/'.$p->id.'/lineas/'.$p->items()->first()->id.'/quitar')->assertSessionHas('error', fn ($m) => str_contains($m, 'anula el cobro'));
    }
}
