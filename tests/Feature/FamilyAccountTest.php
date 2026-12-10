<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Models\PaymentItem;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing;
use App\Support\Terms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Lo que la familia hace sola en la app: la bienvenida, cambiar la forma de pago y darse de baja. */
class FamilyAccountTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    private Student $kid;

    private Subscription $sub;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Marta García', 'role' => 'member', 'welcomed_at' => now()]);
        $this->kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'García', 'modality' => 'clasico', 'status' => 'active']);
        $this->sub = Subscription::create(['student_id' => $this->kid->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
            'current_period_start' => '2026-12-01', 'current_period_end' => '2026-12-31', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);
    }

    private function terms(): void
    {
        $this->actingAs($this->admin)->post('/admin/ajustes/condiciones', ['file' => UploadedFile::fake()->create('condiciones.pdf', 20, 'application/pdf')]);
        Terms::flush();
    }

    /* ---------- Bienvenida ---------- */

    public function test_first_visit_shows_the_app_once_and_then_lets_in(): void
    {
        $this->family->forceFill(['welcomed_at' => null])->save();

        $this->actingAs($this->family)->get('/app/pagos')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertOk()
            ->assertSee('Esta es la app de la escuela')->assertSee('recupera la clase')->assertSee('Entrar en la app')
            ->assertDontSee('tabbar', false)->assertDontSee('class="steps"', false);
        $this->actingAs($this->family)->post('/app/bienvenida/app')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertRedirect('/app/pagos')->assertSessionHas('ok');
        $this->assertNotNull($this->family->fresh()->welcomed_at);

        // Ya no vuelve a salir.
        $this->actingAs($this->family)->get('/app')->assertOk();
        $this->actingAs($this->family)->get('/app/bienvenida')->assertRedirect('/app');
    }

    public function test_welcome_asks_for_terms_and_offers_the_card_without_charging(): void
    {
        config(['services.stripe.key' => 'pk_test_x', 'services.stripe.secret' => 'sk_test_x']);
        $this->sub->update(['billing_mode' => 'card']);
        $this->terms();
        $this->family->forceFill(['welcomed_at' => null])->save();

        // 1. La app
        $this->actingAs($this->family)->get('/app')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertOk()->assertSee('class="steps"', false)->assertSee('Esta es la app de la escuela')->assertSee('Continuar');
        $this->actingAs($this->family)->post('/app/bienvenida/app');

        // 2. Las condiciones: no se pueden saltar ni marcar sin abrirlas.
        $this->actingAs($this->family)->get('/app/bienvenida')->assertOk()->assertSee('Lee y acepta las condiciones')->assertSee('Abrir y leer');
        $this->actingAs($this->family)->post('/app/bienvenida/condiciones')->assertNotFound();
        $this->actingAs($this->family)->get('/app/clases')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->post('/app/condiciones', ['terms' => '1'])->assertSessionHasErrors('terms');
        $this->actingAs($this->family)->get('/condiciones')->assertOk();
        $this->actingAs($this->family)->post('/app/condiciones', ['terms' => '1'])->assertRedirect('/app/bienvenida');

        // 3. La tarjeta: se explica que no se cobra nada y se puede dejar para luego.
        $this->actingAs($this->family)->get('/app/bienvenida')->assertOk()->assertSee('Guarda tu tarjeta para las cuotas')
            ->assertSee('Ahora no se cobra nada')->assertSee('5 ene 2027')->assertSee('Ahora no');
        $this->actingAs($this->family)->post('/app/bienvenida/tarjeta')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertRedirect('/app/clases')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'guardar tu tarjeta en Mi cuenta'));
        $this->assertSame(0, Payment::count());

        // En Inicio se le sigue recordando, sin bloquear.
        $this->actingAs($this->family)->get('/app')->assertOk()->assertSee('Añadir tarjeta');
        $this->actingAs($this->family)->get('/app/perfil')->assertOk()->assertSee('Sin tarjeta, las cuotas se pagan en la escuela');
    }

    public function test_returning_account_only_has_to_accept_new_terms(): void
    {
        $this->terms();

        $this->actingAs($this->family)->get('/app')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertOk()->assertSee('Abrir y leer')->assertDontSee('class="steps"', false)->assertDontSee('Esta es la app de la escuela');
        $this->actingAs($this->family)->get('/condiciones');
        $this->actingAs($this->family)->post('/app/condiciones', ['terms' => '1'])->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertRedirect('/app');
        $this->actingAs($this->family)->get('/app')->assertOk();

        // Quien no tiene alumnos (o es del equipo) no pasa por la bienvenida.
        $this->actingAs($this->admin)->get('/app')->assertOk();
    }

    /* ---------- Forma de pago ---------- */

    public function test_family_changes_how_it_pays_from_the_next_renewal(): void
    {
        // Paga hasta enero: la renovación de febrero cae a mitad de trimestre.
        $this->sub->update(['current_period_end' => '2027-01-31', 'next_charge_on' => '2027-02-05']);

        $this->actingAs($this->family)->get('/app/pagos')->assertOk()->assertSee('Cambiar forma de pago');
        $this->actingAs($this->family)->get('/app/pago/'.$this->kid->id)->assertOk()
            ->assertSee('La que tienes')->assertSee('138 €')->assertSee('92 €')   // trimestre: febrero y marzo, 2 de 3 meses
            ->assertSee('405 €')->assertSee('270 €');                             // curso: de febrero a septiembre, 8 de 12 meses

        $this->actingAs($this->family)->post('/app/pago/'.$this->kid->id, ['period' => 'semanal'])->assertSessionHasErrors('period');
        $this->actingAs($this->family)->post('/app/pago/'.$this->kid->id, ['period' => 'trimestral'])->assertRedirect('/app/pagos')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '5 feb 2027') && str_contains($m, '92 €') && str_contains($m, '138 €') && str_contains($m, 'no cambia nada ni se cobra nada'));
        $this->assertSame(['mensual', 'trimestral', 5000], [$this->sub->refresh()->period, $this->sub->next_period, $this->sub->amount_cents]);
        $this->assertSame(1, AuditLog::where('action', 'student.plan')->where('student_id', $this->kid->id)->count());
        $this->actingAs($this->family)->get('/app/pagos')->assertSee('Desde ese día, pago trimestral');
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=pagos')->assertOk()->assertSee('Cambio pedido')->assertSee('lo pidió la familia en la app');
        Mail::assertNothingSent();

        // Guardar la suscripción en el admin sin tocar el periodo no pierde lo que pidió la familia.
        $form = ['weekly' => 1, 'period' => 'mensual', 'amount' => '50.00', 'status' => 'active', 'next_charge_on' => '2027-02-05', 'billing_mode' => 'manual'];
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form);
        $this->assertSame('trimestral', $this->sub->refresh()->next_period);

        // Se arrepiente y vuelve a pedirlo.
        $this->actingAs($this->family)->post('/app/pago/'.$this->kid->id, ['period' => 'mensual'])->assertSessionHas('ok', fn ($m) => str_contains($m, 'Cambio anulado'));
        $this->assertNull($this->sub->refresh()->next_period);
        $this->actingAs($this->family)->post('/app/pago/'.$this->kid->id, ['period' => 'trimestral']);

        // Llega la renovación: primera cuota hasta fin de trimestre y, desde abril, la trimestral entera.
        Carbon::setTestNow('2027-02-05 08:00:00');
        app(Billing::class)->runRenewals();
        $item = PaymentItem::where('student_id', $this->kid->id)->where('kind', 'period')->firstOrFail();
        $this->assertSame([9200, '2027-02-01', '2027-03-31'], [$item->amount_cents, $item->period_start->toDateString(), $item->period_end->toDateString()]);
        $this->sub->refresh();
        $this->assertSame(['trimestral', null, 13800, '2027-03-31'], [$this->sub->period, $this->sub->next_period, $this->sub->amount_cents, $this->sub->current_period_end->toDateString()]);
        $this->assertSame(4, $this->sub->next_charge_on->month);

        Carbon::setTestNow($this->sub->next_charge_on->copy()->setTime(8, 0));
        app(Billing::class)->runRenewals();
        $second = PaymentItem::where('student_id', $this->kid->id)->where('kind', 'period')->latest('id')->first();
        $this->assertSame([13800, '2027-06-30'], [$second->amount_cents, $second->period_end->toDateString()]);
    }

    public function test_plan_and_leave_are_only_for_your_own_students(): void
    {
        $other = User::create(['email' => 'otra@example.com', 'name' => 'Otra', 'role' => 'member', 'welcomed_at' => now()]);
        Student::create(['guardian_id' => $other->id, 'first_name' => 'Ajena', 'last_name' => 'X', 'modality' => 'clasico', 'status' => 'active']);

        $this->actingAs($other)->get('/app/pago/'.$this->kid->id)->assertNotFound();
        $this->actingAs($other)->post('/app/pago/'.$this->kid->id, ['period' => 'anual'])->assertNotFound();
        $this->actingAs($other)->post('/app/baja/'.$this->kid->id, ['reason' => 'precio'])->assertNotFound();
        $this->assertSame([null, null], [$this->sub->refresh()->next_period, $this->sub->ends_on]);
    }

    /* ---------- Baja ---------- */

    public function test_family_leaves_at_the_end_of_what_is_paid_and_the_school_is_told(): void
    {
        $this->sub->update(['next_period' => 'trimestral']);
        $this->actingAs($this->family)->get('/app/baja/'.$this->kid->id)->assertOk()
            ->assertSee('31 dic 2026')->assertSee('No se cobra ninguna cuota más')->assertSee('data-confirm', false)->assertDontSee('Impago');

        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id, [])->assertSessionHasErrors('reason');
        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id, ['reason' => 'impago'])->assertSessionHasErrors('reason');
        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id, ['reason' => 'horario', 'note' => 'Coincide con inglés'])
            ->assertRedirect('/app/pagos')->assertSessionHas('ok', fn ($m) => str_contains($m, '31 dic 2026') && str_contains($m, 'email de confirmación') && str_contains($m, 'avisado a la escuela'));

        $this->sub->refresh();
        $this->assertSame(['2026-12-31', null, null, 'active'], [$this->sub->ends_on->toDateString(), $this->sub->next_charge_on, $this->sub->next_period, $this->sub->status]);
        $this->assertSame(['active', 'horario'], [$this->kid->refresh()->status, $this->kid->cancel_reason]);
        $this->assertSame(1, AuditLog::where('action', 'student.leave')->where('student_id', $this->kid->id)->where('details', 'like', '%pedida desde la app%')->count());
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('familia@example.com') && $m->heading === 'Baja tramitada');
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('admin@example.com') && $m->heading === 'Baja pedida: Lucía García'
            && str_contains(implode(' ', $m->lines), 'Coincide con inglés') && str_contains((string) $m->url, '/admin/alumnos/'.$this->kid->id));

        // Sigue viendo sus clases y puede arrepentirse; lo demás queda cerrado.
        $this->actingAs($this->family)->get('/app/pagos')->assertOk()->assertSee('Baja el 31 dic 2026')->assertSee('Anular la baja')->assertDontSee('Cambiar forma de pago');
        $this->actingAs($this->family)->post('/app/pago/'.$this->kid->id, ['period' => 'anual'])->assertSessionHas('error');

        // No se cobra la siguiente cuota y, pasado el último día, queda de baja.
        Carbon::setTestNow('2027-01-05 08:00:00');
        app(Billing::class)->runRenewals();
        $this->assertSame(0, Payment::count());
        $this->assertSame(['cancelled', 'horario'], [$this->kid->refresh()->status, $this->kid->cancel_reason]);
        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id.'/anular')->assertSessionHas('error');
    }

    public function test_a_leave_can_be_undone_before_its_date(): void
    {
        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id, ['reason' => 'precio']);
        Mail::fake();

        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id.'/anular')->assertRedirect('/app/pagos')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Baja anulada') && str_contains($m, '5 ene 2027'));
        $this->sub->refresh();
        $this->assertSame([null, '2027-01-05'], [$this->sub->ends_on, $this->sub->next_charge_on->toDateString()]);
        $this->assertNull($this->kid->refresh()->cancel_reason);
        $this->assertSame(1, AuditLog::where('action', 'student.stay')->count());
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('admin@example.com') && $m->heading === 'Baja anulada: Lucía García');

        Carbon::setTestNow('2027-01-05 08:00:00');
        app(Billing::class)->runRenewals();
        $this->assertSame(5000, Payment::firstOrFail()->amount_cents);
    }

    public function test_leave_is_immediate_with_nothing_paid_and_team_email_can_be_turned_off(): void
    {
        config(['school.notify.leave' => false]);
        $this->sub->update(['current_period_end' => '2026-11-30', 'next_charge_on' => '2026-12-12']);

        $this->actingAs($this->family)->get('/app/baja/'.$this->kid->id)->assertOk()->assertSee('desde hoy');
        $this->actingAs($this->family)->post('/app/baja/'.$this->kid->id, ['reason' => 'otro'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'desde hoy'));
        $this->assertSame(['cancelled', 'cancelled'], [$this->kid->refresh()->status, $this->sub->refresh()->status]);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('familia@example.com'));
        Mail::assertNotSent(Notice::class, fn ($m) => $m->hasTo('admin@example.com'));
    }
}
