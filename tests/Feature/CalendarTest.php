<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Absence;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Agenda;
use App\Services\Finance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ClassGroup $monday;

    private ClassGroup $wednesday;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00'); // miércoles
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $base = ['modality' => 'linea', 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true];
        $this->monday = ClassGroup::create($base + ['weekday' => 1]);
        $this->wednesday = ClassGroup::create($base + ['weekday' => 3]);
    }

    private function student(string $email, ClassGroup $group, string $status = 'active'): Student
    {
        $g = User::create(['email' => $email, 'name' => 'Familia '.$email, 'role' => 'member']);
        $s = Student::create(['guardian_id' => $g->id, 'first_name' => 'Peque', 'last_name' => $email, 'modality' => 'linea', 'status' => $status]);
        if ($status === 'active') {
            $s->groups()->attach($group->id, ['since' => today()]);
        }

        return $s;
    }

    public function test_holiday_has_no_class_cannot_be_booked_and_gives_no_recovery(): void
    {
        $ana = $this->student('ana@example.com', $this->monday);
        $luis = $this->student('luis@example.com', $this->wednesday);
        // Luis avisa de su clase del miércoles 16 y la quiere recuperar el lunes 21.
        [$ok] = app(Agenda::class)->cancel($luis, $this->wednesday->sessionOn('2026-12-16'));
        $this->assertTrue($ok);
        $absence = Absence::first();
        [$ok] = app(Agenda::class)->bookRecovery($absence, $this->monday->sessionOn('2026-12-21'));
        $this->assertTrue($ok);

        $this->actingAs($this->admin)->post('/admin/calendario/festivos', ['name' => 'Navidad', 'starts_on' => '2026-12-21', 'ends_on' => '2027-01-06'])
            ->assertSessionHas('ok');

        $s = ClassSession::findFor($this->monday->id, '2026-12-21');
        $this->assertTrue($s->cancelled);
        $this->assertSame('Navidad', $s->cancel_reason);
        $this->assertNotNull($s->holiday_id);
        // Sesión que aún no existía: se crea ya cancelada.
        $this->assertTrue(ClassSession::findFor($this->wednesday->id, '2027-01-06')->cancelled);
        // La recuperación reservada en el festivo se libera y se avisa; no se crea recuperación para Ana.
        $this->assertNull($absence->refresh()->recovery_session_id);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('luis@example.com') && str_contains($m->heading, 'Sin clase'));
        Mail::assertNotSent(Notice::class, fn ($m) => $m->hasTo('ana@example.com'));
        $this->assertSame(0, Absence::where('student_id', $ana->id)->count());
        // No se puede reservar ni aparece como opción.
        $options = app(Agenda::class)->recoveryOptions($luis, Carbon::parse('2027-01-10'));
        $this->assertEmpty(array_filter($options, fn ($o) => $o->date->between('2026-12-21', '2027-01-06')));
        [$ok] = app(Agenda::class)->bookRecovery($absence->refresh(), $this->monday->sessionOn('2026-12-28'));
        $this->assertFalse($ok);
        // Ana no puede "avisar" de una clase que no hay.
        [$ok] = app(Agenda::class)->cancel($ana, $this->monday->sessionOn('2026-12-28'));
        $this->assertFalse($ok);

        // Quitar el festivo reactiva las clases.
        $this->actingAs($this->admin)->post('/admin/calendario/festivos/'.Holiday::first()->id.'/borrar')->assertSessionHas('ok');
        $this->assertFalse(ClassSession::findFor($this->monday->id, '2026-12-21')->cancelled);
        $this->assertSame(0, Holiday::count());
    }

    public function test_school_cancellation_notifies_everyone_and_gives_free_recovery(): void
    {
        $ana = $this->student('ana@example.com', $this->monday);
        $bea = $this->student('bea@example.com', $this->monday);
        $trial = $this->student('prueba@example.com', $this->monday, 'trial');
        $session = $this->monday->sessionOn('2026-12-14');
        $trial->update(['trial_session_id' => $session->id]);
        // Bea ya había avisado: no recibe otra recuperación.
        app(Agenda::class)->cancel($bea, $session);

        $this->actingAs($this->admin)->post('/admin/sesiones/'.$this->monday->id.'/2026-12-14/cancelar', ['reason' => 'Pista ocupada'])
            ->assertSessionHas('ok');

        $session->refresh();
        $this->assertTrue($session->cancelled);
        $this->assertSame('Pista ocupada', $session->cancel_reason);
        $this->assertNull($trial->refresh()->trial_session_id);
        foreach (['ana@example.com', 'bea@example.com', 'prueba@example.com'] as $to) {
            Mail::assertSent(Notice::class, fn ($m) => $m->hasTo($to) && in_array('Motivo: Pista ocupada', $m->lines, true));
        }
        $free = Absence::where('student_id', $ana->id)->first();
        $this->assertTrue((bool) $free->by_school);
        $this->assertSame('2027-01-14', $free->recover_until->toDateString());
        $this->assertSame(1, Absence::where('student_id', $bea->id)->count());
        // La de la escuela no cuenta en el límite mensual.
        $this->assertSame(0, $ana->absencesInMonth(now()));
        $this->assertSame(1, $bea->absencesInMonth(now()));
        $this->assertDatabaseHas('audit_logs', ['action' => 'session.cancel', 'details' => 'Pista ocupada']);

        // Sin motivo no se puede cancelar.
        $this->actingAs($this->admin)->post('/admin/sesiones/'.$this->monday->id.'/2026-12-21/cancelar', ['reason' => ''])->assertSessionHasErrors('reason');

        // Reactivar retira la recuperación regalada que no se ha usado.
        $this->actingAs($this->admin)->post('/admin/sesiones/'.$this->monday->id.'/2026-12-14/reactivar')->assertSessionHas('ok');
        $this->assertFalse($session->refresh()->cancelled);
        $this->assertSame(0, Absence::where('student_id', $ana->id)->count());
        $this->assertSame(1, Absence::where('student_id', $bea->id)->count());
    }

    public function test_disabling_a_group_needs_a_reason_and_notifies_students(): void
    {
        $this->student('ana@example.com', $this->monday);
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->monday->id.'/disponibilidad', [])->assertSessionHasErrors('reason');
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->monday->id.'/disponibilidad', ['reason' => 'Obras en la pista'])->assertSessionHas('ok');
        $this->monday->refresh();
        $this->assertFalse($this->monday->active);
        $this->assertSame('Obras en la pista', $this->monday->inactive_reason);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('ana@example.com') && in_array('Motivo: Obras en la pista', $m->lines, true));
        // Editar la clase no la reactiva por accidente.
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->monday->id, ['modality' => 'linea', 'weekday' => 1, 'starts_at' => '18:30', 'ends_at' => '19:30', 'capacity' => 12]);
        $this->assertFalse($this->monday->refresh()->active);
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->monday->id.'/disponibilidad')->assertSessionHas('ok');
        $this->assertTrue($this->monday->refresh()->active);
        $this->assertNull($this->monday->inactive_reason);
        $this->actingAs($this->admin)->get('/admin/calendario')->assertRedirect('/admin/clases?vista=mes');
        foreach (['semana', 'mes', 'lista'] as $v) {
            $this->actingAs($this->admin)->get('/admin/clases?vista='.$v)->assertOk()->assertSee('Festivos y vacaciones');
        }
    }

    public function test_money_numbers_for_month_and_season(): void
    {
        $ana = $this->student('ana@example.com', $this->monday);
        $pay = fn (int $cents, string $paidAt, int $refunded = 0, ?string $refundedAt = null) => Payment::create([
            'token' => bin2hex(random_bytes(8)), 'user_id' => $ana->guardian_id, 'kind' => 'renewal', 'amount_cents' => $cents,
            'status' => $refunded >= $cents ? 'refunded' : 'paid', 'paid_at' => $paidAt, 'refunded_cents' => $refunded, 'refunded_at' => $refundedAt,
        ]);
        $pay(5000, '2026-12-05 09:00');
        $pay(3000, '2026-12-06 09:00', 1000, '2026-12-08 10:00');
        $pay(4000, '2026-11-05 09:00', 4000, '2026-12-02 10:00'); // cobrado en noviembre, devuelto en diciembre
        Payment::create(['token' => 'x1', 'user_id' => $ana->guardian_id, 'kind' => 'renewal', 'amount_cents' => 2500, 'status' => 'pending']);

        $m = Finance::month(today());
        $this->assertSame(8000, $m['collected']);
        $this->assertSame(5000, $m['refunded']);
        $this->assertSame(3000, $m['net']);

        Subscription::create(['student_id' => $ana->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 6000, 'status' => 'active',
            'next_charge_on' => '2027-01-05']);
        $this->assertSame(6000, Finance::forecastMonth(Carbon::parse('2027-01-01'))['amount']);

        $season = Finance::season();
        $this->assertSame('2026/27', $season['label']);
        $this->assertSame(12000 - 5000, $season['collected']); // 3 cobros de la temporada menos devoluciones
        $this->assertSame(2500, $season['open']);
        $this->assertSame(9 * 6000, $season['projected']); // enero a septiembre
        $this->assertSame(7000 + 2500 + 54000, $season['total']);
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Previsión de la temporada');
    }
}
