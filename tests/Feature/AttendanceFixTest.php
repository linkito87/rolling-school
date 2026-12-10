<?php

namespace Tests\Feature;

use App\Models\Absence;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Corregir la asistencia de un día desde el panel: marcar a quien vino y quitar una marca puesta por error. */
class AttendanceFixTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $laura;

    private ClassGroup $tuesday;

    private ClassGroup $thursday;

    private Student $lucia;

    private Student $pablo;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 12:00:00'); // jueves
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Ana Admin', 'role' => 'admin']);
        $this->laura = User::create(['email' => 'laura@example.com', 'name' => 'Laura Monitor', 'role' => 'monitor']);
        $make = fn (int $day) => ClassGroup::create(['modality' => 'clasico', 'level_id' => Level::first()->id, 'weekday' => $day,
            'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true, 'monitor_id' => $this->laura->id]);
        $this->tuesday = $make(2);
        $this->thursday = $make(4);
        ClassGroup::query()->update(['created_at' => '2026-09-01 10:00:00']); // las clases llevan meses dándose
        $family = User::create(['email' => 'familia@example.com', 'name' => 'Marta García', 'role' => 'member']);
        $kid = fn (string $name) => Student::create(['guardian_id' => $family->id, 'first_name' => $name, 'last_name' => 'García', 'modality' => 'clasico', 'status' => 'active']);
        $this->lucia = $kid('Lucía');
        $this->pablo = $kid('Pablo');
        $this->lucia->groups()->attach($this->tuesday->id);
        $this->pablo->groups()->attach($this->thursday->id);
    }

    private function url(ClassGroup $group, string $date): string
    {
        return '/admin/sesiones/'.$group->id.'/'.$date;
    }

    public function test_the_day_shows_who_came_and_opening_it_creates_nothing(): void
    {
        $this->actingAs($this->admin)->get($this->url($this->tuesday, '2026-12-08'))->assertOk()
            ->assertSee('Martes 8 dic 2026')->assertSee('Nadie pasó lista este día')->assertSee('Lucía García')->assertSee('Sin marcar')->assertSee('Marcar que vino')
            ->assertSee('Añadir a alguien de otra clase')->assertDontSee('Quitar asistencia');
        $this->assertSame(0, ClassSession::count());
        // No es martes: esa clase no existe ese día. Y un día que aún no ha llegado no se puede marcar.
        $this->actingAs($this->admin)->get($this->url($this->tuesday, '2026-12-09'))->assertNotFound();
        $this->actingAs($this->admin)->get($this->url($this->tuesday, '2026-12-15'))->assertOk()->assertSee('Este día aún no ha llegado')->assertDontSee('Marcar que vino');
        $this->actingAs($this->admin)->post($this->url($this->tuesday, '2026-12-15').'/asistencia', ['student' => $this->lucia->id, 'present' => 1])->assertSessionHas('error');
        $this->assertSame(0, Attendance::count());
        // Solo el equipo: un monitor pasa lista en su app.
        $this->actingAs($this->laura)->get($this->url($this->tuesday, '2026-12-08'))->assertForbidden();
        // Se llega desde el Calendario, la ficha de la clase y la ficha del alumno.
        $this->actingAs($this->admin)->get('/admin/calendario?fecha=2026-12-08')->assertOk()->assertSee($this->url($this->tuesday, '2026-12-08'), false)->assertSee('Ver la lista y la asistencia de este día');
        $this->actingAs($this->admin)->get('/admin/clases/'.$this->tuesday->id.'?tab=fechas')->assertOk()->assertSee('Días pasados')->assertSee($this->url($this->tuesday, '2026-12-08'), false);
    }

    public function test_marking_and_removing_attendance_is_logged_in_the_student_history(): void
    {
        $post = fn (int $present) => $this->actingAs($this->admin)->from($this->url($this->tuesday, '2026-12-08'))
            ->post($this->url($this->tuesday, '2026-12-08').'/asistencia', ['student' => $this->lucia->id, 'present' => $present]);
        $post(1)->assertRedirect($this->url($this->tuesday, '2026-12-08'))->assertSessionHas('ok', 'Lucía García consta como que vino el martes 8 dic 2026 (Fijo). No se avisa a la familia.');
        $att = Attendance::first();
        $this->assertSame([$this->lucia->id, 'regular', $this->admin->id], [$att->student_id, $att->kind, $att->checked_by]);
        $this->actingAs($this->admin)->get($this->url($this->tuesday, '2026-12-08'))->assertOk()->assertSee('Vino')->assertSee('Ana Admin')->assertSee('Quitar asistencia')->assertSee('Pasada');
        // En la ficha del alumno sale ese día, con su botón para quitarla.
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->lucia->id.'?tab=clases')->assertOk()->assertSee('Martes 8 dic')->assertSee('¿Quitar esta asistencia?', false)->assertSee('Añadir asistencia');
        $post(1)->assertSessionHas('ok', 'Lucía García ya tenía la asistencia marcada el martes 8 dic 2026. No ha cambiado nada.');
        $post(0)->assertSessionHas('ok', 'Asistencia quitada: Lucía García consta como que no vino el martes 8 dic 2026. No se avisa a la familia.');
        $this->assertSame(0, Attendance::count());
        $this->assertSame(['attendance.remove', 'attendance.add'], AuditLog::where('student_id', $this->lucia->id)->latest('id')->pluck('action')->all());
        $this->assertStringContainsString('Martes 8 dic 2026', AuditLog::latest('id')->first()->details);
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->lucia->id.'?tab=historial')->assertOk()->assertSee('Quita asistencia')->assertSee('Marca asistencia');
    }

    public function test_a_walk_in_recovery_is_given_back_when_the_mark_is_removed(): void
    {
        // Pablo avisó de una clase suya y tiene una por recuperar. Se le marca por error en la clase del martes.
        $absence = Absence::create(['student_id' => $this->pablo->id, 'class_session_id' => $this->thursday->sessionOn('2026-12-03')->id, 'recover_until' => '2027-03-01']);
        $this->actingAs($this->admin)->get($this->url($this->tuesday, '2026-12-08'))->assertOk()->assertSee('Pablo García')->assertSee('1 por recuperar');
        $this->actingAs($this->admin)->post($this->url($this->tuesday, '2026-12-08').'/asistencia', ['student' => $this->pablo->id, 'present' => 1])
            ->assertSessionHas('ok', 'Pablo García consta como que vino el martes 8 dic 2026 (Recupera). Se le ha descontado una clase por recuperar. No se avisa a la familia.');
        $session = ClassSession::where('class_group_id', $this->tuesday->id)->first();
        $this->assertSame($session->id, $absence->fresh()->recovery_session_id);
        $this->assertSame($absence->id, Attendance::first()->absence_id);
        $this->actingAs($this->admin)->get($this->url($this->tuesday, '2026-12-08'))->assertOk()->assertSee('se le devuelve la clase por recuperar');
        // Al quitar la marca vuelve a tener su clase por recuperar.
        $this->actingAs($this->admin)->post($this->url($this->tuesday, '2026-12-08').'/asistencia', ['student' => $this->pablo->id, 'present' => 0])
            ->assertSessionHas('ok', 'Asistencia quitada: Pablo García consta como que no vino el martes 8 dic 2026. Se le devuelve la clase por recuperar. No se avisa a la familia.');
        $this->assertNull($absence->fresh()->recovery_session_id);
        $this->assertTrue($absence->fresh()->isOpen());
        // Una recuperación reservada de antemano sigue reservada aunque se quite la marca: fue la familia quien la gastó.
        $absence->update(['recovery_session_id' => $session->id]);
        $this->actingAs($this->admin)->post($this->url($this->tuesday, '2026-12-08').'/asistencia', ['student' => $this->pablo->id, 'present' => 1]);
        $this->assertNull(Attendance::first()->absence_id);
        $this->actingAs($this->admin)->post($this->url($this->tuesday, '2026-12-08').'/asistencia', ['student' => $this->pablo->id, 'present' => 0]);
        $this->assertSame($session->id, $absence->fresh()->recovery_session_id);
    }

    public function test_attendance_can_be_added_from_the_student_file_and_not_on_a_cancelled_day(): void
    {
        $from = '/admin/alumnos/'.$this->lucia->id.'?tab=clases';
        $add = fn (ClassGroup $g, string $date) => $this->actingAs($this->admin)->from($from)->post('/admin/alumnos/'.$this->lucia->id.'/asistencia', ['group' => $g->id, 'date' => $date]);
        $add($this->tuesday, '2026-12-09')->assertRedirect($from)->assertSessionHas('error', 'Esa clase es los martes: el 9 dic 2026 no hay.');
        $add($this->tuesday, '2026-12-01')->assertRedirect($from)->assertSessionHas('ok');
        // En una clase que no es la suya y sin nada por recuperar, queda como clase extra.
        $add($this->thursday, '2026-12-03')->assertSessionHas('ok', 'Lucía García consta como que vino el jueves 3 dic 2026 (Extra). No se avisa a la familia.');
        $this->assertSame(['extra', 'regular'], Attendance::orderBy('kind')->pluck('kind')->all());
        // Un día cancelado no admite asistencia nueva.
        $this->tuesday->sessionOn('2026-11-24')->update(['cancelled' => true, 'cancel_reason' => 'Pista ocupada']);
        $add($this->tuesday, '2026-11-24')->assertSessionHas('error');
        $this->assertSame(2, Attendance::count());
    }
}
