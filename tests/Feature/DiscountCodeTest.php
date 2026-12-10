<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Discount;
use App\Models\DiscountUse;
use App\Models\Payment;
use App\Models\Price;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Proration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Descuentos con código: quién puede usarlos, cuántas veces, en la inscripción y en la app de familias. */
class DiscountCodeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    private Student $kid;

    private Student $other;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia Pérez', 'role' => 'member', 'welcomed_at' => now()]);
        $this->kid = $this->student('Lucía');
        $this->other = $this->student('Pablo');
    }

    private function student(string $name, ?User $of = null): Student
    {
        $s = Student::create(['guardian_id' => ($of ?? $this->family)->id, 'first_name' => $name, 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        Subscription::create(['student_id' => $s->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
            'current_period_start' => '2026-12-01', 'current_period_end' => '2026-12-31', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);

        return $s;
    }

    public function test_code_and_uses_are_set_in_fees_page(): void
    {
        $base = ['name' => 'Verano', 'type' => 'percent', 'value' => 10, 'duration' => 'forever'];
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', $base)->assertSessionHasErrors('access');
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', $base + ['access' => 'code', 'code' => 'a!'])->assertSessionHas('error');
        // Sin usos máximos: cualquiera que tenga el código.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', $base + ['access' => 'code', 'code' => ' verano 26 '])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Código VERANO26') && str_contains($m, 'sin límite de usos'));
        $d = Discount::firstOrFail();
        $this->assertSame(['VERANO26', null, false, null], [$d->code, $d->max_uses, $d->isManual(), $d->usesLeft()]);
        // El código no se repite entre descuentos en vigor.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Otro'] + $base + ['access' => 'code', 'code' => 'VERANO26'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'Ya hay otro descuento'));
        $this->assertSame(1, Discount::count());

        // Asignado a mano: ni código ni usos, aunque lleguen en el formulario.
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos', ['name' => 'Hermanos'] + $base + ['access' => 'manual', 'code' => 'HERMANOS', 'max_uses' => 3])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Solo lo asigna el equipo'));
        $manual = Discount::where('name', 'Hermanos')->firstOrFail();
        $this->assertSame([null, null, true], [$manual->code, $manual->max_uses, $manual->isManual()]);

        // Ya usado: lo que descuenta no cambia, pero el código y los usos sí. El máximo no baja de lo ya usado.
        $this->assertNull($d->assignTo($this->kid));
        $this->assertNull($d->assignTo($this->other));
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$d->id, ['name' => 'Cambiado', 'type' => 'percent', 'value' => 50, 'duration' => 'once', 'access' => 'code', 'code' => 'VERANO27', 'max_uses' => 1])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'han usado 2 alumnos'));
        $this->actingAs($this->admin)->post('/admin/ajustes/descuentos/'.$d->id, ['name' => 'Cambiado', 'type' => 'percent', 'value' => 50, 'duration' => 'once', 'access' => 'code', 'code' => 'VERANO27', 'max_uses' => 2])
            ->assertSessionHas('ok');
        $d->refresh();
        $this->assertSame(['Verano', 10, 'forever', 'VERANO27', 2, true], [$d->name, (int) $d->percent, $d->duration, $d->code, $d->max_uses, $d->isSpent()]);

        $this->actingAs($this->admin)->get('/admin/ajustes')->assertOk()->assertSee('Quién puede usarlo')->assertSee('VERANO27')
            ->assertSee('2 de 2 usos')->assertSee('agotado')->assertSee('Lo asigna el equipo');
        $this->assertSame(3, AuditLog::where('action', 'discount.save')->count());
    }

    public function test_the_maximum_of_uses_also_binds_the_team(): void
    {
        $d = Discount::create(['name' => 'Amigo', 'percent' => 10, 'duration' => 'forever', 'code' => 'AMIGO', 'max_uses' => 1]);

        // En bloque: llega hasta donde hay usos y dice quién se queda sin él.
        $this->actingAs($this->admin)->post('/admin/alumnos/bloque', ['action' => 'descuento', 'ids' => [$this->kid->id, $this->other->id], 'discount_id' => $d->id])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'aplicado a 1 alumno') && str_contains($m, '1 alumno se queda sin él'));
        $this->assertSame([1, 4500, 5000], [$d->refresh()->times_used, $this->kid->subscription->refresh()->amount_cents, $this->other->subscription->refresh()->amount_cents]);
        $this->assertSame('team', DiscountUse::firstOrFail()->source);

        // Quitárselo y volver a ponérselo al mismo alumno no gasta otro uso; a otro ya no se le puede poner.
        $this->kid->subscription->setDiscount(null);
        $this->assertNull($d->assignTo($this->kid->refresh()));
        $this->assertSame(1, $d->refresh()->times_used);
        $this->assertStringContainsString('ya ha gastado sus usos', $d->assignTo($this->other));
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->other->id)->assertOk()->assertSee('sin usos libres');

        // Con un uso más, ya se puede; el asignado a mano no tiene límite.
        $d->update(['max_uses' => 2]);
        $this->assertNull($d->assignTo($this->other->refresh()));
        $manual = Discount::create(['name' => 'Hermanos', 'percent' => 10, 'duration' => 'forever']);
        $this->assertSame([null, false, 'Hermanos (−10 %) · todas las cuotas'], [$manual->usesLeft(), $manual->isSpent(), $manual->optionLabel()]);
    }

    public function test_a_family_uses_a_code_when_signing_up(): void
    {
        $d = Discount::create(['name' => 'Bienvenida', 'percent' => 50, 'duration' => 'forever', 'code' => 'HOLA', 'max_uses' => 1]);
        Discount::create(['name' => 'Hermanos', 'percent' => 10, 'duration' => 'forever']);
        $form = ['name' => 'Marta García', 'email' => 'marta@example.com', 'phone' => '600000000', 'terms' => '1', 'students' => [
            ['self' => '0', 'first_name' => 'Sara', 'last_name' => 'García', 'birthdate' => '2016-05-05', 'modality' => 'clasico', 'weekly' => '1', 'period' => 'mensual'],
            ['self' => '0', 'first_name' => 'Hugo', 'last_name' => 'García', 'birthdate' => '2014-05-05', 'modality' => 'clasico', 'weekly' => '1', 'period' => 'mensual'],
        ]];

        // El resumen de la inscripción lo comprueba sin gastar nada.
        $this->getJson('/api/descuento?codigo=hola')->assertOk()->assertJson(['ok' => true, 'code' => 'HOLA', 'percent' => 50, 'once' => false, 'left' => 1]);
        $this->getJson('/api/descuento?codigo=NOEXISTE')->assertOk()->assertJson(['ok' => false]);
        $this->getJson('/api/descuento?codigo=Hermanos')->assertOk()->assertJson(['ok' => false]);

        // Un código que no existe no deja seguir y no crea nada.
        $this->withSession(['terms_opened' => 'web'])->post('/inscripcion', $form + ['discount_code' => 'nada'])->assertSessionHasErrors('discount_code');
        $this->assertNull(User::where('email', 'marta@example.com')->first());

        // Solo queda un uso: se lo lleva el primer alumno y se dice quién se queda sin él.
        $res = $this->withSession(['terms_opened' => 'web'])->post('/inscripcion', $form + ['discount_code' => ' hola ']);
        $payment = Payment::firstOrFail();
        $res->assertRedirect('/pago/'.$payment->token)->assertSessionHas('error', fn ($m) => str_contains($m, 'Hugo se queda sin el descuento'));
        $price = Price::for('clasico', 1, 'mensual')->amount_cents;
        $fee = (int) config('school.enrollment_fee_cents');
        $this->assertSame(2 * $fee + Proration::amount((int) round($price / 2), 1, today()) + Proration::amount($price, 1, today()), $payment->amount_cents);
        $sara = Student::where('first_name', 'Sara')->firstOrFail();
        $this->assertSame([$d->id, (int) round($price / 2)], [$sara->subscription->discount_id, $sara->subscription->amount_cents]);
        $this->assertSame([1, 'signup', true], [$d->refresh()->times_used, DiscountUse::firstOrFail()->source, $d->isSpent()]);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('student_id', $sara->id)->count());
        $this->get('/pago/'.$payment->token)->assertOk()->assertSee('Bienvenida');

        // Agotado: otra familia ya no puede usarlo.
        $this->post('/salir');
        $this->withSession(['terms_opened' => 'web'])->post('/inscripcion', ['email' => 'otra@example.com', 'discount_code' => 'HOLA'] + $form)->assertSessionHasErrors('discount_code');

        // Si esa inscripción se queda sin pagar y el equipo elimina al alumno, el uso vuelve a estar libre.
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$sara->id.'/eliminar');
        $this->assertSoftDeleted($sara);
        $this->assertSame([0, false, 0], [$d->refresh()->times_used, $d->isSpent(), DiscountUse::count()]);
    }

    public function test_a_family_uses_a_code_in_its_app(): void
    {
        $d = Discount::create(['name' => 'Verano', 'amount_cents' => 500, 'duration' => 'forever', 'code' => 'VERANO26', 'max_uses' => 1]);
        Discount::create(['name' => 'Hermanos', 'percent' => 10, 'duration' => 'forever']);
        $this->actingAs($this->family)->get('/app/pagos')->assertOk()->assertSee('¿Tienes un código de descuento?')->assertSee('Para quién es')->assertSee('Ahora no se cobra nada');

        $this->actingAs($this->family)->post('/app/descuento', ['student' => $this->kid->id, 'code' => 'nada'])->assertSessionHas('error', fn ($m) => str_contains($m, 'no existe'));
        // Uno que solo asigna el equipo no vale como código, aunque se acierte el nombre.
        $this->actingAs($this->family)->post('/app/descuento', ['student' => $this->kid->id, 'code' => 'Hermanos'])->assertSessionHas('error');
        $this->assertNull($this->kid->subscription->refresh()->discount_id);

        $this->actingAs($this->family)->post('/app/descuento', ['student' => $this->kid->id, 'code' => 'verano26'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Código VERANO26 aplicado') && str_contains($m, 'la cuota de Lucía queda en 45 €') && str_contains($m, 'Ahora no se cobra nada'));
        $this->assertSame([$d->id, 4500, 5000], [$this->kid->subscription->refresh()->discount_id, $this->kid->subscription->amount_cents, $this->kid->subscription->base_cents]);
        $this->assertSame([1, 'app'], [$d->refresh()->times_used, DiscountUse::firstOrFail()->source]);
        $this->assertSame(1, AuditLog::where('action', 'student.discount')->where('student_id', $this->kid->id)->count());
        $this->actingAs($this->family)->get('/app/pagos')->assertSee('Con el descuento Verano');

        // No se repite ni se junta con otro, y el único uso ya está gastado para el hermano.
        $this->actingAs($this->family)->post('/app/descuento', ['student' => $this->kid->id, 'code' => 'VERANO26'])->assertSessionHas('error', fn ($m) => str_contains($m, 'ya tiene este descuento'));
        $this->actingAs($this->family)->post('/app/descuento', ['student' => $this->other->id, 'code' => 'VERANO26'])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'todas las veces'));
        $this->assertNull($this->other->subscription->refresh()->discount_id);

        // Solo para alumnos de la propia cuenta, y no con la baja tramitada.
        $stranger = $this->student('Ajeno', User::create(['email' => 'otra@example.com', 'name' => 'Otra', 'role' => 'member', 'welcomed_at' => now()]));
        $this->actingAs($this->family)->post('/app/descuento', ['student' => $stranger->id, 'code' => 'VERANO26'])->assertNotFound();
        $d->update(['max_uses' => null]);
        $this->other->subscription->update(['ends_on' => '2026-12-31']);
        $this->actingAs($this->family)->post('/app/descuento', ['student' => $this->other->id, 'code' => 'VERANO26'])->assertSessionHas('error', fn ($m) => str_contains($m, 'baja'));
        $this->assertSame(1, $d->refresh()->times_used);
    }

    public function test_a_restored_discount_loses_a_code_that_is_taken(): void
    {
        $old = Discount::create(['name' => 'Viejo', 'percent' => 10, 'duration' => 'forever', 'code' => 'PROMO', 'max_uses' => 5]);
        $old->delete();
        Discount::create(['name' => 'Nuevo', 'percent' => 20, 'duration' => 'forever', 'code' => 'PROMO']);
        $this->actingAs($this->admin)->post('/admin/papelera/descuentos/'.$old->id.'/restaurar')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'recuperado') && str_contains($m, 'sin su código PROMO'));
        $this->assertSame([null, true, 20], [$old->refresh()->code, $old->isManual(), (int) Discount::byCode('promo')->percent]);
    }
}
