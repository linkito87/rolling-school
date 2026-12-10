<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\ClassGroup;
use App\Models\Discount;
use App\Models\Level;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Descuentos sobre la cuota, pausa de la cuota y baja con motivo. */
class DiscountPauseTest extends TestCase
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
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia Pérez', 'role' => 'member']);
        $this->kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        $this->sub = Subscription::create(['student_id' => $this->kid->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
            'current_period_start' => '2026-12-01', 'current_period_end' => '2026-12-31', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);
    }

    public function test_discount_types_are_managed_in_fees_page(): void
    {
        $this->actingAs($this->admin)->get('/admin/ajustes')->assertOk()->assertSee('Descuentos')->assertSee('+ Añadir descuento')->assertSee('+ Añadir nivel');
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Hermanos', 'type' => 'percent', 'value' => 10])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Hermanos (−10 %)'));
        $d = Discount::firstOrFail();
        $this->assertSame(4500, $d->apply(5000));
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$d->id, ['name' => 'Hermanos', 'type' => 'amount', 'value' => '7.50'])->assertSessionHas('ok');
        $this->assertSame(4250, $d->refresh()->apply(5000));
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Mal', 'type' => 'percent', 'value' => 150])->assertSessionHas('error');

        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$d->id.'/eliminar')->assertSessionHas('ok');
        $this->assertSoftDeleted($d);
        $this->assertSame(1, AuditLog::where('action', 'discount.remove')->count());
    }

    public function test_levels_keep_working_from_their_dialogs(): void
    {
        $l = Level::create(['name' => 'Iniciación', 'position' => 1]);
        $this->actingAs($this->admin)->post('/admin/ajustes/niveles', ['levels' => [$l->id => ['name' => 'Inicio', 'position' => 3]]])->assertSessionHas('ok');
        $this->assertSame(['Inicio', 3], [$l->refresh()->name, $l->position]);
        $this->actingAs($this->admin)->post('/admin/ajustes/niveles', ['new' => 'Competición'])->assertSessionHas('ok');
        $this->assertSame((int) Level::where('name', '!=', 'Competición')->max('position') + 1, Level::where('name', 'Competición')->value('position'));
    }

    public function test_discount_is_applied_on_the_base_fee_and_never_twice(): void
    {
        $d = Discount::create(['name' => 'Hermanos', 'percent' => 10]);
        $form = ['weekly' => 1, 'period' => 'mensual', 'amount' => '50.00', 'status' => 'active', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual', 'discount_id' => $d->id];

        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form)
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '45 €') && str_contains($m, 'Hermanos'));
        $this->assertSame([4500, 5000, $d->id], [$this->sub->refresh()->amount_cents, $this->sub->base_cents, $this->sub->discount_id]);

        // Guardar otra vez el mismo formulario no vuelve a descontar.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form);
        $this->assertSame(4500, $this->sub->refresh()->amount_cents);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('student_id', $this->kid->id)->count());

        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=pagos')->assertOk()->assertSee('Hermanos (−10 %)')->assertSee('value="50.00"', false);
        $this->actingAs($this->family)->get('/app')->assertOk()->assertSee('Hermanos (−10 %)');
        $this->actingAs($this->admin)->get('/admin/alumnos?descuento='.$d->id)->assertOk()->assertSee('Lucía');

        // Quitarlo devuelve la tarifa.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', ['discount_id' => ''] + $form);
        $this->assertSame([5000, null, null], [$this->sub->refresh()->amount_cents, $this->sub->base_cents, $this->sub->discount_id]);
    }

    public function test_bulk_discount_skips_cancelled_and_expires_on_its_date(): void
    {
        $d = Discount::create(['name' => 'Beca', 'amount_cents' => 1000]);
        $gone = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Pablo', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'cancelled']);
        Subscription::create(['student_id' => $gone->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'cancelled', 'billing_mode' => 'manual']);

        $this->actingAs($this->admin)->post('/admin/alumnos/bloque', ['action' => 'descuento', 'ids' => [$this->kid->id, $gone->id], 'discount_id' => $d->id, 'discount_until' => '2027-01-31'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'aplicado a 1 alumno') && str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame(4000, $this->sub->refresh()->amount_cents);
        $this->assertSame(5000, $gone->subscription->refresh()->amount_cents);
        Mail::assertNothingSent();

        // La cuota de enero sale con descuento; en febrero ya ha caducado.
        app(Billing::class)->runRenewals(Carbon::parse('2027-01-05'));
        $item = $this->family->payments()->latest('id')->first()->items->first();
        $this->assertSame(4000, $item->amount_cents);
        $this->assertStringContainsString('Beca', $item->description);
        app(Billing::class)->runRenewals(Carbon::parse('2027-02-01'));
        $this->assertSame([5000, null], [$this->sub->refresh()->amount_cents, $this->sub->discount_id]);
    }

    public function test_pause_stops_charges_keeps_the_place_and_resumes_alone(): void
    {
        $group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $this->kid->groups()->attach($group->id);

        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/pausa', ['until' => '2026-12', 'notify' => 0])->assertSessionHas('error');
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/pausa', ['until' => '2027-03', 'reason' => 'Lesión', 'notify' => 0])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'marzo') && str_contains($m, 'No se ha enviado ningún email'));
        Mail::assertNothingSent();
        $this->sub->refresh();
        $this->assertSame(['paused', '2027-03-01', '2027-03-05'], [$this->sub->status, $this->sub->paused_until->toDateString(), $this->sub->next_charge_on->toDateString()]);
        $this->assertSame(1, $this->kid->groups()->count());

        // Lo pagado sigue valiendo; después no se le espera en clase hasta que vuelve.
        $kid = $this->kid->fresh();
        $this->assertFalse($kid->isPausedOn(Carbon::parse('2026-12-21')));
        $this->assertTrue($kid->isPausedOn(Carbon::parse('2027-01-11')));
        $this->assertFalse($kid->isPausedOn(Carbon::parse('2027-03-01')));

        // En enero y febrero no se cobra nada.
        app(Billing::class)->runRenewals(Carbon::parse('2027-01-05'));
        app(Billing::class)->runRenewals(Carbon::parse('2027-02-05'));
        $this->assertSame(0, $this->family->payments()->count());

        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=pagos')->assertOk()->assertSee('Cuota en pausa hasta marzo')->assertSee('Reanudar ahora');
        $this->actingAs($this->family)->get('/app')->assertOk()->assertSee('Cuota en pausa hasta marzo');
        $this->actingAs($this->admin)->get('/admin/alumnos')->assertOk()->assertSee('Cuota en pausa');

        // El 1 de marzo vuelve a estar activa y el 5 se cobra.
        app(Billing::class)->runRenewals(Carbon::parse('2027-03-01'));
        $this->assertSame(['active', null], [$this->sub->refresh()->status, $this->sub->paused_until]);
        app(Billing::class)->runRenewals(Carbon::parse('2027-03-05'));
        $this->assertSame(1, $this->family->payments()->count());
        $this->assertSame(['student.pause', 'student.resume'], AuditLog::where('student_id', $this->kid->id)->whereIn('action', ['student.pause', 'student.resume'])->orderBy('id')->pluck('action')->all());
    }

    public function test_pause_can_notify_and_be_resumed_by_hand(): void
    {
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/pausa', ['until' => '2027-02', 'notify' => 1])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Le hemos avisado a familia@example.com'));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('familia@example.com') && str_contains($m->heading, 'pausa'));

        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/reanudar')->assertSessionHas('ok');
        $this->assertSame(['active', '2027-01-05'], [$this->sub->refresh()->status, $this->sub->next_charge_on->toDateString()]);
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/reanudar')->assertNotFound();
    }

    public function test_leave_stores_the_reason_and_says_if_it_emails(): void
    {
        // Programada a fin de periodo, sin email.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/baja', ['when' => 'end', 'reason' => 'horario', 'note' => 'Extraescolares', 'notify' => 0])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Baja programada') && str_contains($m, 'No se ha enviado ningún email'));
        Mail::assertNothingSent();
        $this->assertSame(['active', 'horario', '2026-12-31'], [$this->kid->refresh()->status, $this->kid->cancel_reason, $this->sub->refresh()->ends_on->toDateString()]);
        $this->assertSame(1, AuditLog::where('action', 'student.leave')->where('student_id', $this->kid->id)->count());

        // Al llegar la fecha se cierra sola y conserva el motivo.
        app(Billing::class)->runRenewals(Carbon::parse('2027-01-01'));
        $this->kid->refresh();
        $this->assertSame(['cancelled', 'horario', 'Extraescolares'], [$this->kid->status, $this->kid->cancel_reason, $this->kid->cancel_note]);
        $this->assertNotNull($this->kid->cancelled_on);
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=datos')->assertOk()->assertSee('no le encajan los horarios');
        $this->actingAs($this->admin)->get('/admin/alumnos?estado=cancelled&motivo=horario')->assertOk()->assertSee('Lucía');
        $this->actingAs($this->admin)->get('/admin/alumnos?estado=cancelled&motivo=precio')->assertOk()->assertDontSee('Lucía');

        $this->actingAs($this->admin)->get('/admin/alumnos?export=xlsx')->assertOk();

        // Reactivar limpia el motivo.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/reactivar');
        $this->assertSame([null, null], [$this->kid->refresh()->cancel_reason, $this->kid->cancelled_on]);

        // Inmediata y con email.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/baja', ['when' => 'now', 'reason' => 'precio', 'notify' => 1])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Le hemos avisado a familia@example.com'));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('familia@example.com') && $m->heading === 'Baja tramitada');
        $this->assertSame(['cancelled', 'precio'], [$this->kid->refresh()->status, $this->kid->cancel_reason]);
    }
}
