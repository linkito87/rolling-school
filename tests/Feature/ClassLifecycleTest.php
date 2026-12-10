<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Absence;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Level;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Vida de una clase: eliminarla (Papelera y para siempre), cambiarle el horario avisando y hasta dónde la ve la familia. */
class ClassLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    private Student $kid;

    private Subscription $sub;

    private ClassGroup $monday;

    private ClassGroup $wednesday;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00'); // jueves
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Marta García', 'role' => 'member', 'welcomed_at' => now()]);
        $level = Level::first();
        $make = fn (int $day) => ClassGroup::create(['modality' => 'clasico', 'level_id' => $level->id, 'weekday' => $day,
            'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $this->monday = $make(1);
        $this->wednesday = $make(3);
        $this->kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'García', 'modality' => 'clasico', 'status' => 'active']);
        $this->kid->groups()->attach($this->monday->id, ['since' => today()]);
        $this->sub = Subscription::create(['student_id' => $this->kid->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
            'current_period_start' => '2026-12-01', 'current_period_end' => '2026-12-31', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);
    }

    private function other(string $email, string $name, string $status = 'active'): Student
    {
        $u = User::create(['email' => $email, 'name' => 'Familia '.$name, 'role' => 'member', 'welcomed_at' => now()]);

        return Student::create(['guardian_id' => $u->id, 'first_name' => $name, 'last_name' => 'Ruiz', 'modality' => 'clasico', 'status' => $status]);
    }

    /* ---------- Eliminar ---------- */

    public function test_a_class_is_deleted_from_the_list_once_it_has_no_students(): void
    {
        $ids = [$this->monday->id, $this->wednesday->id];
        $this->actingAs($this->admin)->get('/admin/clases')->assertOk()
            ->assertSee('Antes hay que mover a sus alumnos')->assertSee('Se repiten solas todas las semanas');

        // Con alumnos fijos no se elimina: se dice qué día y qué hacer.
        $this->actingAs($this->admin)->post('/admin/clases/eliminar', ['ids' => $ids])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'el lunes tiene alumnos'));
        $this->assertNotSoftDeleted($this->monday);

        // Sin alumnos sí. Lo que había reservado en sus días futuros se libera y se avisa.
        $this->kid->groups()->detach();
        $luis = $this->other('luis@example.com', 'Luis');
        $elsewhere = ClassGroup::create(['modality' => 'clasico', 'weekday' => 5, 'starts_at' => '17:00', 'ends_at' => '18:00', 'capacity' => 10, 'active' => true]);
        $absence = Absence::create(['student_id' => $luis->id, 'class_session_id' => $elsewhere->sessionOn('2026-12-11')->id, 'recover_until' => '2027-01-11',
            'recovery_session_id' => $this->wednesday->sessionOn('2026-12-16')->id]);
        $trial = $this->other('prueba@example.com', 'Ana', 'trial');
        $trial->update(['trial_session_id' => $this->monday->sessionOn('2026-12-14')->id]);

        $this->actingAs($this->admin)->get('/admin/clases')->assertOk()->assertDontSee('Antes hay que mover a sus alumnos')->assertSee('/admin/clases/eliminar', false);
        $this->actingAs($this->admin)->post('/admin/clases/eliminar', ['ids' => $ids])->assertRedirect('/admin/clases')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'lunes y miércoles de 18:00 a 19:00') && str_contains($m, 'Papelera') && str_contains($m, 'han liberado 2 reservas'));
        $this->assertSoftDeleted($this->monday);
        $this->assertSoftDeleted($this->wednesday);
        $this->assertNull($absence->refresh()->recovery_session_id);
        $this->assertTrue($absence->isOpen()); // la clase por recuperar no se pierde
        $this->assertNull($trial->refresh()->trial_session_id);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('luis@example.com') && str_contains($m->heading, 'Sin clase'));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('prueba@example.com'));
        $this->assertSame(2, AuditLog::where('action', 'group.remove')->count());

        // Ya no está en Clases; sí en la Papelera, de donde vuelve.
        $this->actingAs($this->admin)->get('/admin/clases')->assertOk()->assertDontSee('18:00–19:00');
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('Eliminar para siempre')->assertSee('1 día con registro');
        $this->actingAs($this->admin)->post('/admin/papelera/clases/'.$this->monday->id.'/restaurar')->assertRedirect('/admin/clases/'.$this->monday->id);
        $this->assertNotSoftDeleted($this->monday);
    }

    public function test_a_class_in_the_trash_can_be_deleted_for_good_with_all_its_days(): void
    {
        $this->kid->groups()->detach();
        $past = ClassSession::create(['class_group_id' => $this->monday->id, 'date' => '2026-11-30']);
        Attendance::create(['class_session_id' => $past->id, 'student_id' => $this->kid->id, 'kind' => 'regular', 'checked_at' => now()]);
        $absence = Absence::create(['student_id' => $this->kid->id, 'class_session_id' => $this->monday->sessionOn('2026-12-07')->id, 'recover_until' => '2027-01-07']);
        $this->monday->sessionOn('2026-12-21');

        // Solo desde la Papelera.
        $this->actingAs($this->admin)->post('/admin/papelera/clases/'.$this->monday->id.'/para-siempre')->assertNotFound();
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->monday->id.'/eliminar')->assertSessionHas('ok', fn ($m) => str_contains($m, 'Papelera') && str_contains($m, 'No se ha enviado ningún email'));
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('3 días con registro')->assertSee('No se puede deshacer');

        // Una familia aún puede recuperar una clase de este horario: no se le quita.
        $this->actingAs($this->admin)->post('/admin/papelera/clases/'.$this->monday->id.'/para-siempre')
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'puede recuperar') && str_contains($m, '7 ene 2027'));
        $this->assertNotNull(ClassGroup::withTrashed()->find($this->monday->id));

        $absence->update(['recover_until' => '2026-12-09']); // caducada
        $this->actingAs($this->admin)->post('/admin/papelera/clases/'.$this->monday->id.'/para-siempre')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'para siempre') && str_contains($m, '3 días con registro'));
        $this->assertNull(ClassGroup::withTrashed()->find($this->monday->id));
        $this->assertSame([0, 0, 0], [ClassSession::where('class_group_id', $this->monday->id)->count(), Attendance::count(), Absence::count()]);
        $this->assertSame(1, AuditLog::where('action', 'group.purge')->count());
        // El resto sigue como estaba.
        $this->assertNotNull($this->wednesday->fresh());
        $this->assertNotNull($this->kid->fresh());
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertDontSee('Eliminar para siempre');
        $this->actingAs($this->admin)->get('/admin/calendario')->assertOk();
        $this->actingAs($this->admin)->get('/admin/actividad')->assertOk()->assertSee('Elimina una clase para siempre');
    }

    /* ---------- Cambiar el horario ---------- */

    public function test_changing_the_time_prepares_a_notice_for_active_students_only(): void
    {
        $gone = $this->other('baja@example.com', 'Raúl', 'cancelled');
        $gone->groups()->attach($this->wednesday->id);
        $form = ['ids' => [$this->monday->id, $this->wednesday->id], 'days' => [1, 3], 'starts_at' => '18:30', 'ends_at' => '19:30', 'level_id' => $this->monday->level_id];

        // «Guardar» a secas no prepara nada.
        $this->actingAs($this->admin)->post('/admin/clases/horario', ['starts_at' => '18:15', 'ends_at' => '19:15', 'notify' => 0] + $form)
            ->assertRedirect('/admin/clases')->assertSessionHas('ok', fn ($m) => str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame(0, Broadcast::count());

        $this->actingAs($this->admin)->get('/admin/clases')->assertOk()->assertSee('Guardar y avisar por email');
        $res = $this->actingAs($this->admin)->post('/admin/clases/horario', ['notify' => 1] + $form);
        $draft = Broadcast::firstOrFail();
        $res->assertRedirect('/admin/avisos/'.$draft->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'aviso para 1 cuenta') && str_contains($m, 'Todavía no se ha enviado nada'));
        $this->assertSame(['draft', 1, 'familia@example.com'], [$draft->status, $draft->total, $draft->recipients()->first()->user->email]);
        $this->assertStringContainsString('Antes: lunes y miércoles, de 18:15 a 19:15.', $draft->body);
        $this->assertStringContainsString('Ahora: lunes y miércoles, de 18:30 a 19:30.', $draft->body);
        $this->assertSame('18:30', substr($this->monday->refresh()->starts_at, 0, 5));
        $this->actingAs($this->admin)->get('/admin/avisos/'.$draft->id)->assertOk()->assertSee('Cambio de horario')->assertSee('familia@example.com')->assertDontSee('baja@example.com');
        Mail::assertNothingSent();
        $this->assertSame(4, AuditLog::where('action', 'group.time')->count());

        // Sin cambio de hora no hay nada que avisar.
        $this->actingAs($this->admin)->post('/admin/clases/horario', ['notify' => 1] + $form)
            ->assertRedirect('/admin/clases')->assertSessionHas('ok', fn ($m) => str_contains($m, 'no hay nada que avisar'));
        $this->assertSame(1, Broadcast::count());

        // Desde la ficha de un día: cambia de día y de sala.
        $data = ['modality' => 'clasico', 'level_id' => $this->monday->level_id, 'weekday' => 2, 'starts_at' => '18:30', 'ends_at' => '19:30', 'capacity' => 10, 'location' => 'Pista 2'];
        $this->actingAs($this->admin)->get('/admin/clases/'.$this->monday->id.'?tab=datos')->assertOk()->assertSee('Guardar y avisar por email');
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->monday->id, $data + ['notify' => 1])
            ->assertRedirect('/admin/avisos/'.Broadcast::latest('id')->first()->id);
        $second = Broadcast::latest('id')->first();
        $this->assertStringContainsString('Antes: lunes, de 18:30 a 19:30.', $second->body);
        $this->assertStringContainsString('Ahora: martes, de 18:30 a 19:30 · Pista 2.', $second->body);
        // Una clase sin alumnos activos: se guarda y se dice que no hay a quién avisar.
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->wednesday->id, ['weekday' => 4] + $data + ['notify' => 1])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'no hay a quién avisar'));
        $this->assertSame(2, Broadcast::count());
        Mail::assertNothingSent();
    }

    /* ---------- Hasta dónde ve la familia sus clases ---------- */

    public function test_family_sees_classes_as_far_as_paid_plus_a_month_and_no_rows_are_created(): void
    {
        // Pagado hasta el 31 de diciembre: ve hasta el 31 de enero. Lunes del 14 de diciembre al 25 de enero: 7.
        $this->assertSame('2027-01-31', $this->kid->classHorizon()->toDateString());
        $this->assertCount(7, $this->kid->upcomingSessions(until: $this->kid->classHorizon()));
        $this->actingAs($this->family)->get('/app/clases')->assertOk()->assertSee('hasta el 31 ene 2027')->assertSee('No puedo ir')->assertDontSee('clases más');
        $this->actingAs($this->family)->get('/app')->assertOk();
        $this->assertSame(0, ClassSession::count()); // mirar no crea registros

        // Solo se puede avisar de lo que se ve, y de un día en que haya esa clase.
        $cancel = fn (string $date) => $this->actingAs($this->family)->post('/app/clases/'.$this->kid->id.'/cancelar', ['group' => $this->monday->id, 'date' => $date]);
        $cancel('2027-02-01')->assertSessionHas('error');
        $cancel('2026-12-15')->assertSessionHas('error'); // martes
        $this->assertSame(0, ClassSession::count());
        $cancel('2026-12-21')->assertSessionHas('ok');
        $this->assertSame(1, ClassSession::count()); // el registro nace cuando pasa algo

        // Con el curso pagado, el tope es el fin de temporada (30 de septiembre); lo que no cabe se pliega.
        $this->sub->update(['period' => 'anual', 'current_period_end' => '2027-09-30']);
        $this->assertSame('2027-09-30', $this->kid->refresh()->classHorizon()->toDateString());
        $this->actingAs($this->family)->get('/app/clases')->assertOk()->assertSee('clases más, hasta el 30 sep 2027');

        // Con la baja tramitada no se ve nada después de su último día.
        $this->sub->update(['period' => 'mensual', 'current_period_end' => '2026-12-31', 'ends_on' => '2026-12-20', 'next_charge_on' => null]);
        $this->assertSame('2026-12-20', $this->kid->refresh()->classHorizon()->toDateString());
        $this->assertCount(1, $this->kid->upcomingSessions(21));
        $this->actingAs($this->family)->get('/app/clases')->assertOk()->assertSee('el último día antes de la baja');
    }
}
