<?php

namespace Tests\Feature;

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

/** App de monitores: el día de un vistazo y el pase de lista, con el mismo tema claro que la app de familias. */
class MonitorAppTest extends TestCase
{
    use RefreshDatabase;

    private User $laura;

    private User $dani;

    private ClassGroup $morning;

    private ClassGroup $evening;

    private ClassGroup $monday;

    private Student $lucia;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 17:20:00'); // jueves
        $this->laura = User::create(['email' => 'laura@example.com', 'name' => 'Laura Monitor', 'role' => 'monitor']);
        $this->dani = User::create(['email' => 'dani@example.com', 'name' => 'Dani Ruiz', 'role' => 'monitor']);
        $level = Level::first();
        $make = fn (int $day, string $from, string $to, User $who) => ClassGroup::create(['modality' => 'clasico', 'level_id' => $level->id, 'weekday' => $day,
            'starts_at' => $from, 'ends_at' => $to, 'capacity' => 10, 'active' => true, 'monitor_id' => $who->id, 'location' => 'Pista principal']);
        $this->morning = $make(4, '10:00', '11:00', $this->laura);
        $this->evening = $make(4, '18:00', '19:00', $this->laura);
        $this->monday = $make(1, '18:00', '19:00', $this->dani);
        $family = User::create(['email' => 'familia@example.com', 'name' => 'Marta García', 'role' => 'member']);
        $kid = fn (string $name, ?string $notes = null) => Student::create(['guardian_id' => $family->id, 'first_name' => $name, 'last_name' => 'García',
            'modality' => 'clasico', 'status' => 'active', 'health_notes' => $notes]);
        $this->lucia = $kid('Lucía', 'Asma: lleva inhalador en la mochila');
        $pablo = $kid('Pablo');
        $this->lucia->groups()->attach([$this->morning->id, $this->evening->id]);
        $pablo->groups()->attach($this->evening->id);
    }

    public function test_the_day_shows_the_next_class_first_and_what_is_left_to_check(): void
    {
        $this->actingAs($this->laura)->get('/monitor')->assertOk()
            ->assertSee('Hola, Laura')->assertSee('Hoy, jueves, 10 de diciembre: 2 clases')
            // La siguiente clase, en la entrada: empieza en 40 minutos y lleva a pasar lista.
            ->assertSeeInOrder(['Esperas a', 'alumnos', 'Empieza en 40 min', '18:00–19:00', 'Pasar lista', 'El resto del día', '10:00', 'Sin pasar lista'])
            ->assertSee('/monitor/clase/'.$this->evening->id.'/2026-12-10', false)
            // La semana, con un enlace por día, y las dos pestañas.
            ->assertSee('Semana anterior')->assertSee('/monitor?fecha=2026-12-12', false)->assertSee('/monitor?fecha=2026-12-17', false)->assertSee('Jueves, 10 de diciembre (hoy): 2 clases', false)
            ->assertSee('Domingo, 13 de diciembre: sin clases', false)
            ->assertSee('Mis clases')->assertSee('href="/cuenta/seguridad"', false)
            ->assertDontSee('Volver a hoy');

        // Otro día: sin entrada destacada, con el camino de vuelta a hoy.
        $this->actingAs($this->laura)->get('/monitor?fecha=2026-12-14')->assertOk()
            ->assertSee('Lunes, 14 de diciembre')->assertSee('Volver a hoy')->assertSee('No hay clases tuyas este día')->assertDontSee('Pasar lista');
        // Viendo todas se dice de quién es cada una.
        $this->actingAs($this->laura)->get('/monitor?fecha=2026-12-14&todas=1')->assertOk()->assertSee('Dani Ruiz')->assertSee('toda la escuela');
        $this->actingAs($this->laura)->get('/monitor?todas=1')->assertOk()->assertSee('La das tú');
        // Mirar no crea registros de días.
        $this->assertSame(0, ClassSession::count());
    }

    public function test_roll_call_creates_the_day_record_with_the_first_check(): void
    {
        $url = '/monitor/clase/'.$this->evening->id.'/2026-12-10';
        $this->actingAs($this->laura)->get($url)->assertOk()
            ->assertSee('Clases de hoy')->assertSee('Han venido')->assertSee('Lucía García')->assertSee('Asma: lleva inhalador en la mochila')
            ->assertSee('Añadir un alumno de otra clase')->assertSee('data-group="'.$this->evening->id.'"', false)->assertSee('data-date="2026-12-10"', false);
        $this->assertSame(0, ClassSession::count());

        $check = fn (array $data) => $this->actingAs($this->laura)->postJson('/monitor/api/check', $data);
        // Desmarcar en un día sin registro no crea nada.
        $check(['group' => $this->evening->id, 'date' => '2026-12-10', 'student' => $this->lucia->id, 'present' => false])->assertOk()->assertJson(['present' => false]);
        $this->assertSame(0, ClassSession::count());
        // Una fecha que no es de esa clase se rechaza.
        $check(['group' => $this->evening->id, 'date' => '2026-12-11', 'student' => $this->lucia->id, 'present' => true])->assertNotFound();
        $check(['student' => $this->lucia->id, 'present' => true])->assertStatus(422);

        $check(['group' => $this->evening->id, 'date' => '2026-12-10', 'student' => $this->lucia->id, 'present' => true])->assertOk()->assertJson(['kind' => 'regular', 'present' => true]);
        $this->assertSame([1, 1], [ClassSession::count(), Attendance::count()]);
        $this->actingAs($this->laura)->get($url)->assertOk()->assertSee('aria-pressed="true"', false);
        $this->actingAs($this->laura)->get('/monitor')->assertOk()->assertSeeInOrder(['Han venido', 'de 2', 'Seguir con la lista']);

        $check(['group' => $this->evening->id, 'date' => '2026-12-10', 'student' => $this->lucia->id, 'present' => false])->assertOk();
        $this->assertSame(0, Attendance::count());
    }

    public function test_my_account_lives_in_the_tab_bar_with_the_install_link(): void
    {
        $this->actingAs($this->laura)->get('/cuenta/seguridad')->assertOk()
            ->assertSee('Mi cuenta')->assertSee('Instalar la app')->assertSee('light.css', false)->assertSee('href="/monitor"', false);
    }

    public function test_the_team_can_see_the_app_as_a_monitor_and_check_their_classes(): void
    {
        $admin = User::create(['email' => 'admin@example.com', 'name' => 'Ana Admin', 'role' => 'admin']);
        // Sin elegir a nadie ve todas; con un monitor elegido, solo las suyas, y los enlaces conservan la elección.
        $this->actingAs($admin)->get('/monitor')->assertOk()->assertSeeInOrder(['Todas', 'Dani', 'Laura'])
            ->assertSee('/monitor?fecha=2026-12-10&monitor='.$this->laura->id, false);
        $this->actingAs($admin)->get('/monitor?monitor='.$this->laura->id)->assertOk()
            ->assertSee('Clases de Laura')->assertSee('2 clases')->assertSee('Empieza en 40 min')
            ->assertSee('/monitor/clase/'.$this->evening->id.'/2026-12-10?monitor='.$this->laura->id, false)
            ->assertSee('/monitor?fecha=2026-12-12&amp;monitor='.$this->laura->id, false)
            ->assertSee('cada marca queda a tu nombre');
        $this->actingAs($admin)->get('/monitor?monitor='.$this->dani->id)->assertOk()->assertSee('Clases de Dani')->assertSee('Dani no tiene clases este día.');
        // Un día que Laura sustituye a Dani, la clase sale entre las de Laura y no entre las de Dani.
        $this->monday->sessionOn('2026-12-14')->update(['substitute_id' => $this->laura->id]);
        $this->actingAs($admin)->get('/monitor?fecha=2026-12-14&monitor='.$this->laura->id)->assertOk()->assertSee('Sustituye a Dani Ruiz');
        $this->actingAs($admin)->get('/monitor?fecha=2026-12-14&monitor='.$this->dani->id)->assertOk()->assertSee('Dani no tiene clases este día.');
        // Pasa lista por ella: la vuelta conserva el monitor y la marca queda a nombre de quien la pone.
        $this->actingAs($admin)->get('/monitor/clase/'.$this->evening->id.'/2026-12-10?monitor='.$this->laura->id)->assertOk()
            ->assertSee('/monitor?fecha=2026-12-10&amp;monitor='.$this->laura->id, false);
        $this->actingAs($admin)->postJson('/monitor/api/check', ['group' => $this->evening->id, 'date' => '2026-12-10', 'student' => $this->lucia->id, 'present' => true])->assertOk();
        $this->assertSame($admin->id, Attendance::first()->checked_by);
        // Un monitor no puede elegir a otro: sigue viendo lo suyo.
        $this->actingAs($this->dani)->get('/monitor?monitor='.$this->laura->id)->assertOk()->assertSee('Hola, Dani')->assertDontSee('Clases de Laura');
    }

    public function test_a_monitor_can_fix_a_past_day_and_it_stays_in_the_student_history(): void
    {
        // Jueves pasado: marca a Lucía por error y la quita. Las dos cosas quedan en su historial.
        $this->actingAs($this->laura)->get('/monitor/clase/'.$this->evening->id.'/2026-12-03')->assertOk()->assertSee('Este día ya pasó: puedes corregir la lista');
        $check = fn (bool $present) => $this->actingAs($this->laura)->postJson('/monitor/api/check',
            ['group' => $this->evening->id, 'date' => '2026-12-03', 'student' => $this->lucia->id, 'present' => $present])->assertOk();
        $check(true);
        $this->assertSame(1, Attendance::count());
        $check(false);
        $this->assertSame(0, Attendance::count());
        $this->assertSame(['attendance.remove', 'attendance.add'], AuditLog::where('student_id', $this->lucia->id)->latest('id')->pluck('action')->all());
        // Pasar lista hoy es lo normal: no llena el historial.
        $this->actingAs($this->laura)->postJson('/monitor/api/check', ['group' => $this->evening->id, 'date' => '2026-12-10', 'student' => $this->lucia->id, 'present' => true])->assertOk();
        $this->assertSame(2, AuditLog::where('student_id', $this->lucia->id)->count());
    }
}
