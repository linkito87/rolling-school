<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Services\Alerts;
use App\Support\Names;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Revisar datos: nombres en mayúsculas, fechas de nacimiento, niveles eliminados en uso y duplicados. */
class DataReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'MARTA PÉREZ DEL RÍO', 'role' => 'member']);
    }

    private function student(array $attrs): Student
    {
        return Student::create($attrs + ['guardian_id' => $this->family->id, 'modality' => 'clasico', 'status' => 'active', 'birthdate' => '2015-05-01']);
    }

    public function test_names_are_tidied_only_when_all_upper_or_all_lower(): void
    {
        $this->assertSame('Ana María', Names::tidy('ANA MARÍA'));
        $this->assertSame('De la Fuente', Names::tidy('DE LA FUENTE'));
        $this->assertSame('de la Fuente García', Names::tidy('DE LA FUENTE  GARCÍA', true));
        $this->assertSame('García-López', Names::tidy('garcía-lópez', true));
        $this->assertSame("O'Connor", Names::tidy("O'CONNOR", true));
        $this->assertSame('Núñez y Vela', Names::tidy('núñez y vela', true));
        // Con mezcla de mayúsculas y minúsculas se supone escrito a propósito.
        $this->assertSame('McDonald', Names::tidy('McDonald', true));
        $this->assertFalse(Names::needsTidy('Lucía'));
        $this->assertFalse(Names::needsTidy(null));
        $this->assertTrue(Names::needsTidy('LUCÍA'));
    }

    public function test_review_page_lists_what_needs_attention(): void
    {
        $upper = $this->student(['first_name' => 'LUCÍA', 'last_name' => 'PÉREZ DE LA TORRE']);
        $fine = $this->student(['first_name' => 'Pablo', 'last_name' => 'Ruiz']);
        $this->student(['first_name' => 'pablo', 'last_name' => 'RUIZ', 'birthdate' => null, 'level_id' => null]);
        $level = Level::create(['name' => 'Antiguo', 'position' => 99]);
        $group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true, 'level_id' => $level->id]);
        $level->delete();

        $page = $this->actingAs($this->admin)->get('/admin/alumnos/revisar')->assertOk();
        $page->assertSee('Lucía Pérez de la Torre')
            ->assertSee('Marta Pérez del Río')
            ->assertSee('Sin fecha de nacimiento')
            ->assertSee('birth['.Student::where('first_name', 'pablo')->value('id').']', false)
            ->assertSee('Tiene el nivel eliminado «Antiguo»')
            ->assertSee('/admin/clases/'.$group->id.'?tab=datos', false)
            ->assertSee('Posibles duplicados')
            ->assertDontSee('value="s'.$fine->id.'"', false)
            ->assertSee('value="s'.$upper->id.'"', false);

        // El Resumen avisa (informativo: no suma en el contador del menú).
        $alert = collect(Alerts::all())->firstWhere('key', 'review');
        $this->assertSame('info', $alert['level']);
        $this->assertSame(5, $alert['count']); // 2 alumnos + 1 cuenta + 1 sin fecha + 1 clase con nivel eliminado
        $this->assertSame(0, collect(Alerts::all())->where('key', 'review')->where('level', '!=', 'info')->count());
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Datos por revisar');
    }

    public function test_marked_names_are_fixed_and_logged_without_emails(): void
    {
        $a = $this->student(['first_name' => 'LUCÍA', 'last_name' => 'PÉREZ DE LA TORRE', 'contact_first_name' => 'MARTA', 'contact_last_name' => 'DEL RÍO']);
        $b = $this->student(['first_name' => 'HUGO', 'last_name' => 'SANZ']);

        $this->actingAs($this->admin)->post('/admin/alumnos/revisar/nombres', ['ids' => ['s'.$a->id, 'u'.$this->family->id]])
            ->assertRedirect()->assertSessionHas('ok', '2 nombres corregidos. No se ha enviado ningún email.');

        $a->refresh();
        $this->assertSame('Lucía', $a->first_name);
        $this->assertSame('Pérez de la Torre', $a->last_name);
        $this->assertSame('Marta', $a->contact_first_name);
        $this->assertSame('del Río', $a->contact_last_name);
        $this->assertSame('Marta Pérez del Río', $this->family->fresh()->name);
        $this->assertSame('HUGO', $b->fresh()->first_name); // no estaba marcado
        $this->assertSame(1, AuditLog::where('action', 'student.rename')->count());
        $this->assertSame(1, AuditLog::where('action', 'account.rename')->count());
        Mail::assertNothingSent();

        // Sin marcar nada no se hace nada, y no se pueden tocar cuentas del equipo.
        $this->actingAs($this->admin)->post('/admin/alumnos/revisar/nombres', [])->assertSessionHasErrors('ids');
        $this->admin->update(['name' => 'ADMIN']);
        $this->actingAs($this->admin)->post('/admin/alumnos/revisar/nombres', ['ids' => ['u'.$this->admin->id]])->assertSessionHas('ok');
        $this->assertSame('ADMIN', $this->admin->fresh()->name);
    }

    public function test_birthdates_are_saved_only_where_filled(): void
    {
        $a = $this->student(['first_name' => 'Lucía', 'last_name' => 'Pérez', 'birthdate' => null]);
        $b = $this->student(['first_name' => 'Hugo', 'last_name' => 'Sanz', 'birthdate' => null]);
        $c = $this->student(['first_name' => 'Eva', 'last_name' => 'Gil']);

        $this->actingAs($this->admin)->post('/admin/alumnos/revisar/nacimiento', ['birth' => [$a->id => '2014-03-02', $b->id => '', $c->id => '2001-01-01']])
            ->assertSessionHas('ok', '1 fecha guardada.');
        $this->assertSame('2014-03-02', $a->fresh()->birthdate->toDateString());
        $this->assertNull($b->fresh()->birthdate);
        $this->assertSame('2015-05-01', $c->fresh()->birthdate->toDateString()); // ya tenía: no se pisa
        $this->assertSame(1, AuditLog::where('action', 'student.birthdate')->count());

        $this->actingAs($this->admin)->post('/admin/alumnos/revisar/nacimiento', ['birth' => [$b->id => '2030-01-01']])->assertSessionHasErrors();
        $this->actingAs($this->admin)->post('/admin/alumnos/revisar/nacimiento', ['birth' => [$b->id => '']])->assertSessionHas('error');
    }

    public function test_review_is_only_for_the_team(): void
    {
        $this->actingAs($this->family)->get('/admin/alumnos/revisar')->assertForbidden();
        $this->actingAs($this->family)->post('/admin/alumnos/revisar/nombres', ['ids' => ['u'.$this->family->id]])->assertForbidden();
        $this->assertSame('MARTA PÉREZ DEL RÍO', $this->family->fresh()->name);

        // Sin nada que revisar, la página lo dice.
        $this->family->update(['name' => 'Marta Pérez']);
        $this->actingAs($this->admin)->get('/admin/alumnos/revisar')->assertOk()->assertSee('no hay nada que revisar');
    }
}
