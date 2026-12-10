<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\ClassGroup;
use App\Models\Discount;
use App\Models\Level;
use App\Models\Payment;
use App\Models\PaymentItem;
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
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia Pérez', 'role' => 'member', 'welcomed_at' => now()]);
        $this->kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        $this->sub = Subscription::create(['student_id' => $this->kid->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
            'current_period_start' => '2026-12-01', 'current_period_end' => '2026-12-31', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);
    }

    public function test_discount_types_are_managed_in_fees_page(): void
    {
        $this->actingAs($this->admin)->get('/admin/ajustes')->assertOk()->assertSee('Descuentos')->assertSee('Añadir descuento')->assertSee('Añadir nivel');
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Sin duración', 'type' => 'percent', 'value' => 10, 'access' => 'manual'])->assertSessionHasErrors('duration');
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Hermanos', 'type' => 'percent', 'value' => 10, 'duration' => 'forever', 'access' => 'manual'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Hermanos (−10 %)') && str_contains($m, 'todas las cuotas'));
        $d = Discount::firstOrFail();
        $this->assertSame([4500, 'forever', false], [$d->apply(5000), $d->duration, $d->isUsed()]);

        // Mientras nadie lo haya usado se puede editar: importe, tipo y duración.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$d->id, ['name' => 'Bienvenida', 'type' => 'amount', 'value' => '7.50', 'duration' => 'once', 'access' => 'manual'])->assertSessionHas('ok');
        $this->assertSame([4250, true, 'Bienvenida'], [$d->refresh()->apply(5000), $d->isOnce(), $d->name]);
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Mal', 'type' => 'percent', 'value' => 150, 'duration' => 'forever', 'access' => 'manual'])->assertSessionHas('error');
        $this->actingAs($this->admin)->get('/admin/ajustes')->assertSee('Una sola vez')->assertSee('dlg-discount-'.$d->id, false);

        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$d->id.'/eliminar')->assertSessionHas('ok', fn ($m) => str_contains($m, 'Nadie lo tenía') && str_contains($m, 'Papelera'));
        $this->assertSoftDeleted($d);
        $this->assertSame(1, AuditLog::where('action', 'discount.remove')->count());
    }

    public function test_a_used_discount_cannot_be_edited_and_deleting_it_asks_about_its_holders(): void
    {
        $keep = Discount::create(['name' => 'Hermanos', 'percent' => 10, 'duration' => 'forever']);
        $strip = Discount::create(['name' => 'Beca', 'amount_cents' => 1000, 'duration' => 'forever']);
        $other = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Pablo', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        $otherSub = Subscription::create(['student_id' => $other->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active', 'billing_mode' => 'manual']);
        $this->sub->setDiscount($keep);
        $otherSub->setDiscount($strip);
        $this->assertSame([1, true], [$keep->refresh()->times_used, $keep->isUsed()]);

        // Ya lo ha usado alguien: ni el nombre ni el importe cambian, aunque lleguen en el formulario.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$keep->id, ['name' => 'Otro nombre', 'type' => 'percent', 'value' => 50, 'duration' => 'once', 'access' => 'manual'])
            ->assertSessionHas('ok');
        $this->assertSame([10, 'Hermanos', 'forever'], [(int) $keep->refresh()->percent, $keep->name, $keep->duration]);
        $this->actingAs($this->admin)->get('/admin/ajustes')->assertOk()->assertSee('lo que descuenta no se cambia')->assertSee('dlg-discount-del-'.$keep->id, false);

        // Para eliminarlo hay que decidir qué pasa con quien lo tiene.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$keep->id.'/eliminar')->assertSessionHas('error');
        $this->assertNotSoftDeleted($keep);

        // Mantener: lo conserva hasta que se le quite en su ficha, aunque se guarde su suscripción.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$keep->id.'/eliminar', ['holders' => 'mantener'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'lo conserva') && str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSoftDeleted($keep);
        $this->assertSame([4500, $keep->id], [$this->sub->refresh()->amount_cents, $this->sub->discount_id]);
        $form = ['weekly' => 1, 'period' => 'mensual', 'status' => 'active', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual'];
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=pagos')->assertOk()->assertSee('Hermanos (−10 %) · eliminado');
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form + ['discount_id' => $keep->id]);
        $this->assertSame([4500, $keep->id], [$this->sub->refresh()->amount_cents, $this->sub->discount_id]);
        // Un descuento eliminado no se le puede poner a otro alumno.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$other->id.'/suscripcion', $form + ['discount_id' => $keep->id]);
        $this->assertNull($otherSub->refresh()->discount_id);
        $otherSub->setDiscount($strip);

        // Quitar: su cuota vuelve a la tarifa y queda en su historial.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$strip->id.'/eliminar', ['holders' => 'quitar'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Se le ha quitado al alumno que lo tenía'));
        $this->assertSoftDeleted($strip);
        $this->assertSame([5000, null], [$otherSub->refresh()->amount_cents, $otherSub->discount_id]);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('student_id', $other->id)->where('details', 'like', 'Quitado al eliminar%')->count());
    }

    public function test_one_time_discount_is_used_on_the_next_charge_only(): void
    {
        $d = Discount::create(['name' => 'Amigo', 'amount_cents' => 1000, 'duration' => 'once']);
        $form = ['weekly' => 1, 'period' => 'mensual', 'status' => 'active', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual', 'discount_id' => $d->id, 'discount_until' => '2027-06-30'];
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form)->assertSessionHas('ok');
        // El de una sola vez no lleva fecha de fin.
        $this->assertSame([4000, null], [$this->sub->refresh()->amount_cents, $this->sub->discount_until]);
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=pagos')->assertSee('solo el próximo cobro');
        $this->actingAs($this->family)->get('/app/pagos')->assertOk()->assertSee('Solo en el próximo cobro');

        Carbon::setTestNow('2027-01-05 08:00:00');
        app(Billing::class)->runRenewals();
        $item = PaymentItem::where('student_id', $this->kid->id)->where('kind', 'period')->firstOrFail();
        $this->assertSame(4000, $item->amount_cents);
        $this->assertStringContainsString('Amigo', $item->description);
        // Usado: las siguientes cuotas vuelven a la tarifa.
        $this->assertSame([5000, null], [$this->sub->refresh()->amount_cents, $this->sub->discount_id]);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('details', 'like', 'Usado%')->count());

        Carbon::setTestNow('2027-02-05 08:00:00');
        app(Billing::class)->runRenewals();
        $this->assertSame(5000, PaymentItem::where('student_id', $this->kid->id)->where('kind', 'period')->latest('id')->first()->amount_cents);
    }

    public function test_discounts_can_be_chosen_in_a_new_signup(): void
    {
        $once = Discount::create(['name' => 'Bienvenida', 'amount_cents' => 1000, 'duration' => 'once']);
        $forever = Discount::create(['name' => 'Hermanos', 'percent' => 10, 'duration' => 'forever']);
        $this->actingAs($this->admin)->get('/admin/alumnos/nuevo')->assertOk()->assertSee('Bienvenida (−10 €) · solo el próximo cobro')->assertSee('Hermanos (−10 %) · todas las cuotas');
        $alta = fn (string $email, ?int $discount) => $this->actingAs($this->admin)->post('/admin/alumnos', [
            'email' => $email, 'name' => 'Cuenta Nueva', 'first_name' => 'Hija', 'last_name' => 'Nueva', 'birthdate' => '2016-01-01',
            'modality' => 'clasico', 'weekly' => 1, 'period' => 'mensual', 'cobro' => 'enmano', 'method' => 'efectivo', 'discount_id' => $discount,
        ])->assertRedirect();

        // 10 de diciembre: quedan 4 de las 5 semanas. De una sola vez en euros: se resta entero del primer pago.
        $alta('una@example.com', $once->id);
        $s = Student::whereHas('guardian', fn ($q) => $q->where('email', 'una@example.com'))->firstOrFail();
        $pay = Payment::where('user_id', $s->guardian_id)->firstOrFail();
        $this->assertSame([3000, 'paid'], [$pay->amount_cents, $pay->status]);
        // Ya se ha usado en el primer pago: la cuota queda en la tarifa.
        $this->assertSame([5000, null], [$s->subscription->amount_cents, $s->subscription->discount_id]);
        $this->assertSame(1, $once->refresh()->times_used);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('student_id', $s->id)->where('details', 'like', '%en el alta')->count());

        // Recurrente: se prorratea con la cuota y se queda puesto.
        $alta('siempre@example.com', $forever->id);
        $s2 = Student::whereHas('guardian', fn ($q) => $q->where('email', 'siempre@example.com'))->firstOrFail();
        $this->assertSame(3600, Payment::where('user_id', $s2->guardian_id)->firstOrFail()->amount_cents);
        $this->assertSame([4500, $forever->id], [$s2->subscription->amount_cents, $s2->subscription->discount_id]);

        // Uno eliminado ya no se puede elegir.
        $forever->delete();
        $this->actingAs($this->admin)->post('/admin/alumnos', ['email' => 'no@example.com', 'first_name' => 'A', 'last_name' => 'B', 'modality' => 'clasico', 'weekly' => 1, 'period' => 'mensual', 'discount_id' => $forever->id])
            ->assertSessionHasErrors('discount_id');
    }

    public function test_student_list_shows_those_enrolled_unless_asked(): void
    {
        $gone = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Bartolo', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'cancelled', 'cancel_reason' => 'precio']);
        $trial = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Candela', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'trial']);

        $this->actingAs($this->admin)->get('/admin/alumnos')->assertOk()->assertSee('Lucía')->assertSee('Candela')->assertDontSee('Bartolo')->assertSee('En alta');
        $this->actingAs($this->admin)->get('/admin/alumnos?estado=todos')->assertOk()->assertSee('Lucía')->assertSee('Bartolo');
        $this->actingAs($this->admin)->get('/admin/alumnos?estado=cancelled')->assertOk()->assertSee('Bartolo')->assertDontSee('Candela');
        $this->actingAs($this->admin)->get('/admin/alumnos?motivo=precio')->assertOk()->assertSee('Bartolo');
        // Al buscar, avisa de que hay coincidencias entre las bajas en vez de esconderlas.
        $this->actingAs($this->admin)->get('/admin/alumnos?q=Bartolo')->assertOk()->assertSee('1 coincidencia entre los que están de baja')->assertSee('Ver también las bajas');
        $this->actingAs($this->admin)->get('/admin/alumnos?q=Bartolo&estado=todos')->assertOk()->assertSee('Bartolo Pérez');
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
        $form = ['weekly' => 1, 'period' => 'mensual', 'status' => 'active', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual', 'discount_id' => $d->id];

        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form)
            ->assertSessionHas('ok', fn ($m) => str_contains($m, '45 €') && str_contains($m, 'Hermanos'));
        $this->assertSame([4500, 5000, $d->id], [$this->sub->refresh()->amount_cents, $this->sub->base_cents, $this->sub->discount_id]);

        // Guardar otra vez el mismo formulario no vuelve a descontar.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->kid->id.'/suscripcion', $form);
        $this->assertSame(4500, $this->sub->refresh()->amount_cents);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('student_id', $this->kid->id)->count());

        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->kid->id.'?tab=pagos')->assertOk()->assertSee('Hermanos (−10 %)')
            ->assertSee('Tarifa 50 € con el descuento Hermanos (−10 %).')->assertDontSee('Tarifa (€)');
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
