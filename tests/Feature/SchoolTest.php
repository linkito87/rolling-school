<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Absence;
use App\Models\Attendance;
use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Agenda;
use App\Services\Billing;
use App\Services\Proration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SchoolTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00'); // miércoles, 2.ª de las 5 semanas de diciembre
    }

    private function family(int $kids = 1, string $period = 'mensual', int $weekly = 1): array
    {
        $user = User::create(['email' => 'familia@example.com', 'name' => 'Marta García', 'phone' => '600', 'welcomed_at' => now()]);
        $students = [];
        for ($i = 0; $i < $kids; $i++) {
            $s = Student::create(['guardian_id' => $user->id, 'first_name' => 'Hijo'.$i, 'last_name' => 'García',
                'birthdate' => '2015-01-01', 'modality' => 'clasico', 'status' => 'pending_payment']);
            app(Billing::class)->subscribe($s, $weekly, $period);
            $students[] = $s;
        }

        return [$user, $students];
    }

    private function group(array $attrs = []): ClassGroup
    {
        return ClassGroup::create($attrs + ['modality' => 'clasico', 'level_id' => Level::first()->id, 'weekday' => 1,
            'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10]);
    }

    /* ---------- Prorrateo ---------- */

    public function test_weeks_in_month_and_remaining(): void
    {
        $this->assertSame(5, Proration::weeksInMonth(Carbon::parse('2026-12-09')));
        $this->assertSame(4, Proration::remainingWeeks(Carbon::parse('2026-12-09')));
        $this->assertSame(1, Proration::remainingWeeks(Carbon::parse('2026-12-31')));
        $this->assertSame(5, Proration::remainingWeeks(Carbon::parse('2026-12-01')));
        $this->assertSame(4, Proration::weeksInMonth(Carbon::parse('2027-02-10'))); // feb 2027: lunes 1 a domingo 28
        $this->assertSame(3600, Proration::amount(4500, 1, Carbon::parse('2026-12-09'))); // 45 € × 4/5
        // Trimestre natural: ene–mar 2027 toca 14 semanas (lun 28 dic → lun 29 mar); desde el 22 feb quedan 6
        $this->assertSame('2027-01-01', Proration::blockStart(Carbon::parse('2027-02-22'), 3)->toDateString());
        $this->assertSame('2027-03-31', Proration::blockEnd(Carbon::parse('2027-02-22'), 3)->toDateString());
        $this->assertSame(14, Proration::weeksInBlock(Carbon::parse('2027-02-22'), 3));
        $this->assertSame(6, Proration::remainingWeeks(Carbon::parse('2027-02-22'), 3));
        $this->assertSame(5914, Proration::amount(13800, 3, Carbon::parse('2027-02-22'))); // 138 € × 6/14
        // Anual: curso del 1 de octubre al 30 de septiembre
        $this->assertSame('2026-10-01', Proration::blockStart(Carbon::parse('2027-02-10'), 12)->toDateString());
        $this->assertSame('2027-09-30', Proration::blockEnd(Carbon::parse('2027-02-10'), 12)->toDateString());
        $this->assertSame('2027-10-01', Proration::blockStart(Carbon::parse('2027-10-01'), 12)->toDateString());
        $this->assertSame('2026-09-30', Proration::blockEnd(Carbon::parse('2026-09-20'), 12)->toDateString());
    }

    /* ---------- Marca ---------- */

    public function test_pages_and_emails_carry_the_school_logo(): void
    {
        $this->get('/inscripcion')->assertOk()->assertSee('logo-school.svg', false)->assertDontSee('brand__tag', false);
        $html = (new Notice('Hola', ['Un texto']))->render();
        $this->assertStringContainsString('/assets/logo-school-mail.png', $html);
        $this->assertStringNotContainsString('Rolling <span', $html);
        $this->assertFileExists(public_path('assets/logo-school-mail.png'));
        $this->assertFileExists(public_path('assets/logo-school.svg'));
    }

    /* ---------- Inscripción pública ---------- */

    public function test_public_signup_creates_family_and_signup_payment(): void
    {
        $res = $this->withSession(['terms_opened' => 'web'])->post('/inscripcion', [
            'name' => 'Marta García', 'email' => 'Marta@Example.com', 'phone' => '600000000', 'terms' => '1',
            'students' => [
                ['self' => '1', 'first_name' => 'Marta', 'last_name' => 'García', 'birthdate' => '1985-05-05', 'modality' => 'linea', 'weekly' => '1', 'period' => 'mensual'],
                ['self' => '0', 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'birthdate' => '2016-05-05', 'modality' => 'clasico', 'weekly' => '2', 'period' => 'mensual'],
            ],
        ]);
        $payment = Payment::first();
        $res->assertRedirect('/pago/'.$payment->token);
        $user = User::where('email', 'marta@example.com')->first();
        $this->assertCount(2, $user->students);
        $this->assertTrue($user->students->firstWhere('first_name', 'Marta')->is_self);
        // 2 matrículas + 50×4/5 + 92×4/5
        $this->assertSame(2000 * 2 + 4000 + 7360, $payment->amount_cents);
        $this->get('/pago/'.$payment->token)->assertOk()->assertSee('Matrícula');
    }

    public function test_minor_cannot_sign_up_as_self(): void
    {
        $this->withSession(['terms_opened' => 'web'])->post('/inscripcion', [
            'name' => 'Niño', 'email' => 'nino@example.com', 'phone' => '600', 'terms' => '1',
            'students' => [['self' => '1', 'first_name' => 'Niño', 'last_name' => 'X', 'birthdate' => '2014-01-01', 'modality' => 'clasico', 'weekly' => '1', 'period' => 'mensual']],
        ])->assertSessionHas('error');
        $this->assertSame(0, Student::count());
    }

    public function test_existing_email_must_log_in_to_add_students(): void
    {
        User::create(['email' => 'ya@example.com']);
        $this->withSession(['terms_opened' => 'web'])->post('/inscripcion', [
            'name' => 'Intruso', 'email' => 'ya@example.com', 'phone' => '600', 'terms' => '1',
            'students' => [['self' => '0', 'first_name' => 'A', 'last_name' => 'B', 'birthdate' => '2014-01-01', 'modality' => 'clasico', 'weekly' => '1', 'period' => 'mensual']],
        ])->assertRedirect('/entrar?email=ya%40example.com');
        $this->assertSame(0, Student::count());
    }

    /* ---------- Cobros ---------- */

    public function test_paying_signup_activates_subscription_until_day_five(): void
    {
        [$user, [$student]] = $this->family();
        $billing = app(Billing::class);
        $payment = $billing->createSignupPayment($user, [$student], true);
        $billing->markPaid($payment, null, 'efectivo');

        $student->refresh();
        $this->assertSame('trial', $student->status);
        $this->assertSame('active', $student->subscription->status);
        $this->assertSame('2027-01-05', $student->subscription->next_charge_on->toDateString());
        $this->assertSame('R2026-000001', $payment->refresh()->number);
        // idempotente
        $billing->markPaid($payment, null, 'efectivo');
        $this->assertSame(1, Payment::where('status', 'paid')->count());
    }

    public function test_renewals_group_siblings_and_respect_period(): void
    {
        [$user, $kids] = $this->family(2, 'trimestral');
        $billing = app(Billing::class);
        $billing->markPaid($billing->createSignupPayment($user, $kids, true));

        Carbon::setTestNow('2027-01-04 09:00');
        $this->assertSame([0, 0], $billing->runRenewals());

        Carbon::setTestNow('2027-01-05 09:00');
        [$ok, $ko] = $billing->runRenewals();
        $this->assertSame(1, $ok + $ko); // un solo cobro para los dos hermanos
        $renewal = Payment::where('kind', 'renewal')->first();
        $this->assertCount(2, $renewal->items);
        $this->assertSame('2027-03-31', $renewal->items[0]->period_end->toDateString());
        $sub = $kids[0]->subscription->refresh();
        $this->assertSame('2027-04-05', $sub->next_charge_on->toDateString());
        // sin Stripe ni tarjeta: falla y queda impagado
        $this->assertSame('failed', $renewal->status);
        $this->assertSame('past_due', $sub->status);

        // No se vuelve a cobrar el mismo periodo
        Carbon::setTestNow('2027-01-06 09:00');
        $billing->runRenewals();
        $this->assertSame(1, Payment::where('kind', 'renewal')->count());

        // Pagar el cobro fallido reactiva la suscripción
        $billing->markPaid($renewal->refresh(), null, 'efectivo');
        $this->assertSame('active', $sub->refresh()->status);
    }

    public function test_annual_plan_is_prorated_until_october(): void
    {
        [$user, $kids] = $this->family(1, 'anual');
        $billing = app(Billing::class);
        $payment = $billing->createSignupPayment($user, $kids, false);
        $item = $payment->items()->where('kind', 'prorata')->first();
        $this->assertSame('2027-09-30', $item->period_end->toDateString());
        $billing->markPaid($payment, null, 'efectivo');
        $this->assertSame('2027-10-05', $kids[0]->subscription->refresh()->next_charge_on->toDateString());

        Carbon::setTestNow('2027-10-05 09:00');
        $billing->runRenewals();
        $renewal = Payment::where('kind', 'renewal')->first();
        $this->assertSame('2027-10-01', $renewal->items[0]->period_start->toDateString());
        $this->assertSame('2028-09-30', $renewal->items[0]->period_end->toDateString());
    }

    public function test_scheduled_cancellation_stops_billing(): void
    {
        [$user, [$student]] = $this->family();
        $billing = app(Billing::class);
        $billing->markPaid($billing->createSignupPayment($user, [$student], false));
        $student->subscription->update(['ends_on' => '2026-12-31', 'next_charge_on' => null]);

        Carbon::setTestNow('2027-01-05 09:00');
        $billing->runRenewals();
        $this->assertSame(0, Payment::where('kind', 'renewal')->count());
        $this->assertSame('cancelled', $student->refresh()->status);
    }

    /* ---------- Clases, avisos y recuperaciones ---------- */

    private function activeStudent(): array
    {
        [$user, [$student]] = $this->family();
        $billing = app(Billing::class);
        $billing->markPaid($billing->createSignupPayment($user, [$student], true));
        $group = $this->group();
        $student->groups()->attach($group->id, ['since' => today()]);
        $student->update(['status' => 'active']);

        return [$user, $student->refresh(), $group];
    }

    public function test_cancel_limit_two_per_month_and_recovery_window(): void
    {
        [$user, $student, $group] = $this->activeStudent();
        $agenda = app(Agenda::class);
        $dates = $group->datesBetween(today(), today()->addWeeks(4));
        $this->assertTrue($agenda->cancel($student, $group->sessionOn($dates[0]))[0]);
        $this->assertTrue($agenda->cancel($student, $group->sessionOn($dates[1]))[0]);
        [$ok, $msg] = $agenda->cancel($student, $group->sessionOn($dates[2]));
        $this->assertFalse($ok);
        $this->assertStringContainsString('máximo', $msg);
        $this->assertSame('2027-01-09', Absence::first()->recover_until->toDateString());
    }

    public function test_cannot_cancel_too_late(): void
    {
        [$user, $student, $group] = $this->activeStudent();
        Carbon::setTestNow('2026-12-14 17:00'); // la clase del lunes es a las 18:00
        $this->assertFalse(app(Agenda::class)->cancel($student, $group->sessionOn('2026-12-14'))[0]);
    }

    public function test_recover_in_another_class_any_level_with_capacity(): void
    {
        [$user, $student, $group] = $this->activeStudent();
        $other = $this->group(['weekday' => 3, 'level_id' => Level::orderByDesc('position')->first()->id, 'capacity' => 1]);
        $agenda = app(Agenda::class);
        $agenda->cancel($student, $group->sessionOn('2026-12-14'));
        $absence = Absence::first();

        $options = $agenda->recoveryOptions($student, $absence->recover_until);
        $this->assertNotEmpty($options);
        $this->assertTrue(collect($options)->every(fn ($s) => $s->class_group_id === $other->id));

        // Las opciones no crean registros: el del día elegido se crea al reservar.
        $this->assertFalse($options[0]->exists);
        $slot = $options[0]->class_group_id.'|'.$options[0]->date->toDateString();
        $this->actingAs($user)->post('/app/recuperar/'.$absence->id, ['slot' => $slot])->assertRedirect('/app/clases');
        $this->assertSame([$other->id, $options[0]->date->toDateString()], [$absence->refresh()->recoverySession->class_group_id, $absence->recoverySession->date->toDateString()]);
        $this->actingAs($user)->post('/app/recuperar/'.$absence->id, ['slot' => $other->id.'|2026-12-17'])->assertNotFound(); // un jueves: ese día no hay esa clase

        // La plaza ya está cogida: otro alumno no puede reservarla
        [$u2, $s2] = [User::create(['email' => 'b@example.com']), null];
        $s2 = Student::create(['guardian_id' => $u2->id, 'first_name' => 'B', 'last_name' => 'B', 'modality' => 'clasico', 'status' => 'active']);
        $s2->groups()->attach($group->id);
        $a2 = Absence::create(['student_id' => $s2->id, 'class_session_id' => $group->sessionOn('2026-12-21')->id, 'recover_until' => '2027-01-20']);
        $this->assertFalse($agenda->bookRecovery($a2, $options[0])[0]);
    }

    public function test_member_cannot_touch_other_families(): void
    {
        [$user, $student, $group] = $this->activeStudent();
        $other = User::create(['email' => 'otro@example.com']);
        $this->actingAs($other)->post('/app/clases/'.$student->id.'/cancelar', ['group' => $group->id, 'date' => '2026-12-14'])->assertNotFound();
        $this->actingAs($other)->get('/app/recibo/'.Payment::first()->id)->assertNotFound();
        $this->actingAs($other)->get('/admin')->assertForbidden();
        $this->actingAs($other)->get('/monitor')->assertForbidden();
    }

    /* ---------- Monitor ---------- */

    public function test_monitor_checks_attendance_and_walk_in_recovery(): void
    {
        [$user, $student, $group] = $this->activeStudent();
        $monitor = User::create(['email' => 'mon@example.com', 'role' => 'monitor']);
        $group->update(['monitor_id' => $monitor->id]);
        $session = $group->sessionOn('2026-12-14');

        $this->actingAs($monitor)->postJson('/monitor/api/check', ['session' => $session->id, 'student' => $student->id, 'present' => true])
            ->assertOk()->assertJson(['kind' => 'regular']);
        $this->assertSame(1, Attendance::count());

        // Alumno de otra clase con una recuperación pendiente: se descuenta
        $other = $this->group(['weekday' => 3]);
        $visitor = Student::create(['guardian_id' => $user->id, 'first_name' => 'V', 'last_name' => 'V', 'modality' => 'clasico', 'status' => 'active']);
        $visitor->groups()->attach($other->id);
        Absence::create(['student_id' => $visitor->id, 'class_session_id' => $other->sessionOn('2026-12-09')->id, 'recover_until' => '2027-01-09']);
        $this->actingAs($monitor)->postJson('/monitor/api/check', ['session' => $session->id, 'student' => $visitor->id, 'present' => true])
            ->assertJson(['kind' => 'recovery']);
        $this->assertSame($session->id, Absence::where('student_id', $visitor->id)->first()->recovery_session_id);

        $this->actingAs($monitor)->get('/monitor/clase/'.$group->id.'/2026-12-14')->assertOk()->assertSee('Recupera');
        $this->actingAs($monitor)->getJson('/monitor/api/buscar?q=V V')->assertOk();
    }

    /* ---------- Admin ---------- */

    public function test_admin_creates_student_and_sends_payment_link(): void
    {
        $admin = User::create(['email' => 'admin@example.com', 'role' => 'admin']);
        $this->actingAs($admin)->post('/admin/alumnos', [
            'email' => 'nuevo@example.com', 'name' => 'Padre Nuevo', 'first_name' => 'Hija', 'last_name' => 'Nueva',
            'birthdate' => '2016-01-01', 'modality' => 'linea', 'weekly' => 1, 'period' => 'mensual', 'send' => '1',
        ])->assertRedirect();
        $payment = Payment::first();
        $this->assertSame(4000, $payment->amount_cents); // 50×4/5, sin matrícula
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('nuevo@example.com') && $m->url === $payment->payUrl());

        $student = Student::first();
        $group = $this->group(['modality' => 'linea']);
        $this->actingAs($admin)->post('/admin/alumnos/'.$student->id.'/prueba', ['slot' => $group->id.'|2026-12-14'])->assertRedirect();
        $this->assertNotNull($student->refresh()->trial_session_id);

        $this->actingAs($admin)->post('/admin/pagos/'.$payment->id.'/pagado', ['method' => 'efectivo']);
        $this->actingAs($admin)->post('/admin/alumnos/'.$student->id.'/grupos', ['level_id' => Level::first()->id, 'groups' => [$group->id]]);
        $this->assertSame('active', $student->refresh()->status);

        // 1 clase/semana: no se pueden asignar 2 grupos
        $g2 = $this->group(['modality' => 'linea', 'weekday' => 4]);
        $this->actingAs($admin)->post('/admin/alumnos/'.$student->id.'/grupos', ['groups' => [$group->id, $g2->id]])->assertSessionHas('error');
    }

    public function test_admin_pages_render(): void
    {
        [$user, $student, $group] = $this->activeStudent();
        $admin = User::create(['email' => 'admin@example.com', 'role' => 'admin']);
        foreach (['/admin', '/admin/alumnos', '/admin/alumnos/nuevo', '/admin/alumnos/'.$student->id, '/admin/titulares/'.$user->id,
            '/admin/clases', '/admin/clases/'.$group->id, '/admin/pagos', '/admin/pagos/1', '/admin/equipo', '/admin/ajustes'] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
        foreach (['/app', '/app/clases', '/app/pagos', '/app/perfil'] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
    }
}
