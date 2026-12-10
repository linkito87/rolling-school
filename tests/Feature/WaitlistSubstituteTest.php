<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Alerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Lista de espera de una clase, sustituciones de un día y cambio de cuenta de un alumno. */
class WaitlistSubstituteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $monitor;

    private User $other;

    private User $family;

    private ClassGroup $group;

    private Student $kid;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00'); // jueves
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->monitor = User::create(['email' => 'laura@example.com', 'name' => 'Laura', 'role' => 'monitor']);
        $this->other = User::create(['email' => 'dani@example.com', 'name' => 'Dani', 'role' => 'monitor']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia Pérez', 'role' => 'member', 'welcomed_at' => now()]);
        $this->group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 1,
            'active' => true, 'monitor_id' => $this->monitor->id]);
        $this->kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        Subscription::create(['student_id' => $this->kid->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
            'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);
    }

    public function test_waitlist_holds_students_and_people_who_are_not_students_yet(): void
    {
        $url = '/admin/clases/'.$this->group->id;
        $this->actingAs($this->admin)->post($url.'/espera', [])->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->post($url.'/espera', ['student_id' => $this->kid->id, 'note' => 'Prefiere lunes'])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'No se ha enviado ningún email'));
        $this->actingAs($this->admin)->post($url.'/espera', ['student_id' => $this->kid->id])->assertSessionHas('error');
        $this->actingAs($this->admin)->post($url.'/espera', ['name' => 'Carla Ruiz', 'phone' => '600111222'])->assertSessionHas('ok');
        Mail::assertNothingSent();

        $this->actingAs($this->admin)->get($url.'?tab=espera')->assertOk()->assertSee('Lista de espera')->assertSee('Lucía Pérez')->assertSee('Carla Ruiz')
            ->assertSee('Todavía no es alumno')->assertSee('Hay 1 plaza libre')->assertSee('Dar la plaza');
        $this->actingAs($this->admin)->get('/admin/clases')->assertOk()->assertSee('2 en espera');

        // Hay plaza y gente esperando: sale en el Resumen.
        $alert = collect(Alerts::all())->firstWhere('key', 'waitlist');
        $this->assertSame([2, $url.'?tab=espera'], [$alert['count'], $alert['url']]);

        // Sin email no se puede avisar; con email se avisa y sigue en la lista.
        $carla = WaitlistEntry::where('name', 'Carla Ruiz')->firstOrFail();
        $this->actingAs($this->admin)->post($url.'/espera/'.$carla->id.'/avisar')->assertSessionHas('error');
        $mine = WaitlistEntry::where('student_id', $this->kid->id)->firstOrFail();
        $this->actingAs($this->admin)->post($url.'/espera/'.$mine->id.'/avisar')->assertSessionHas('ok', fn ($m) => str_contains($m, 'familia@example.com'));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('familia@example.com') && str_contains($m->heading, 'plaza libre'));
        $this->assertNotNull($mine->refresh()->notified_at);

        // Dar la plaza: entra en la clase y sale de la lista.
        $this->actingAs($this->admin)->post($url.'/espera/'.$mine->id.'/plaza', ['notify' => 0])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'ya tiene plaza') && str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame([$this->group->id], $this->kid->groups()->pluck('class_groups.id')->all());
        $this->assertSoftDeleted($mine);
        $this->assertNull(collect(Alerts::all())->firstWhere('key', 'waitlist')); // ya está completa

        $this->actingAs($this->admin)->post($url.'/espera/'.$carla->id.'/quitar')->assertSessionHas('ok');
        $this->assertSoftDeleted($carla);
        $this->assertSame(['waitlist.add', 'waitlist.notify', 'waitlist.place'], AuditLog::where('student_id', $this->kid->id)->where('action', 'like', 'waitlist.%')->orderBy('id')->pluck('action')->all());

        // Un aviso de otra clase no sirve aquí.
        $otherGroup = ClassGroup::create(['modality' => 'clasico', 'weekday' => 2, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 5, 'active' => true]);
        $e = $otherGroup->waitlist()->create(['name' => 'Otro']);
        $this->actingAs($this->admin)->post($url.'/espera/'.$e->id.'/quitar')->assertNotFound();
    }

    public function test_leaving_a_class_reminds_about_the_waitlist(): void
    {
        $this->kid->groups()->attach($this->group->id);
        $this->group->waitlist()->create(['name' => 'Carla Ruiz']);
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->group->id.'/alumnos/'.$this->kid->id.'/quitar')
            ->assertRedirect('/admin/clases/'.$this->group->id.'?tab=espera')->assertSessionHas('ok', fn ($m) => str_contains($m, 'hay 1 persona en lista de espera'));
    }

    public function test_substitute_gives_the_class_that_day_only(): void
    {
        $monday = '2026-12-14';
        $url = '/admin/sesiones/'.$this->group->id.'/'.$monday.'/sustituto';
        $this->actingAs($this->admin)->post('/admin/sesiones/'.$this->group->id.'/2026-12-15/sustituto', ['substitute_id' => $this->other->id])->assertNotFound();
        $this->actingAs($this->admin)->post($url, ['substitute_id' => $this->family->id])->assertSessionHasErrors('substitute_id');

        $this->actingAs($this->admin)->post($url, ['substitute_id' => $this->other->id, 'notify' => 1])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'Dani') && str_contains($m, 'dani@example.com'));
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('dani@example.com') && str_contains($m->heading, 'Sustitución'));
        $this->assertSame($this->other->id, ClassSession::where('date', $monday)->value('substitute_id'));

        // Ese lunes la ve el sustituto y no la monitora habitual; el siguiente, al revés.
        $this->actingAs($this->other)->get('/monitor?fecha='.$monday)->assertOk()->assertSee('Sustituyes a Laura');
        $this->actingAs($this->monitor)->get('/monitor?fecha='.$monday)->assertOk()->assertSee('No hay clases tuyas');
        $this->actingAs($this->monitor)->get('/monitor?fecha='.$monday.'&todas=1')->assertOk()->assertSee('Sustituye Dani');
        $this->actingAs($this->monitor)->get('/monitor?fecha=2026-12-21')->assertOk()->assertDontSee('No hay clases tuyas');
        $this->actingAs($this->other)->get('/monitor?fecha=2026-12-21')->assertOk()->assertSee('No hay clases tuyas');
        $this->actingAs($this->other)->get('/monitor/clase/'.$this->group->id.'/'.$monday)->assertOk()->assertSee('Hoy sustituyes a Laura');

        $this->actingAs($this->admin)->get('/admin/clases/'.$this->group->id.'?tab=fechas')->assertOk()->assertSee('Sustituye a Laura')->assertSee('Cambiar sustituto');
        $this->actingAs($this->admin)->get('/admin/calendario?fecha='.$monday)->assertOk()->assertSee('Dani (sust.)');

        // Quitar el sustituto: vuelve la habitual, sin email.
        $this->actingAs($this->admin)->post($url, ['substitute_id' => ''])->assertSessionHas('ok', fn ($m) => str_contains($m, 'monitor habitual') && str_contains($m, 'No se ha enviado ningún email'));
        $this->assertNull(ClassSession::where('date', $monday)->value('substitute_id'));
        $this->assertSame(2, AuditLog::where('action', 'session.substitute')->count());
    }

    public function test_student_moves_to_another_account_and_payments_stay(): void
    {
        $url = '/admin/alumnos/'.$this->kid->id.'/cuenta';
        $this->actingAs($this->admin)->post($url, ['email' => 'FAMILIA@example.com'])->assertSessionHas('error');
        // Cuenta que no existe: hace falta el nombre.
        $this->actingAs($this->admin)->post($url, ['email' => 'padre@example.com'])->assertSessionHas('error');
        $this->assertSame($this->family->id, $this->kid->refresh()->guardian_id);

        $this->actingAs($this->admin)->post($url, ['email' => 'Padre@Example.com', 'name' => 'Jorge Pérez', 'notify' => 1])
            ->assertRedirect('/admin/alumnos/'.$this->kid->id.'?tab=acceso')
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'padre@example.com') && str_contains($m, 'siguen en familia@example.com') && str_contains($m, 'no tiene tarjeta') && str_contains($m, 'enlace de acceso'));
        $to = User::where('email', 'padre@example.com')->firstOrFail();
        $this->assertSame(['member', 'Jorge Pérez'], [$to->role, $to->name]);
        $this->assertSame($to->id, $this->kid->refresh()->guardian_id);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('padre@example.com'));
        $this->assertSame(1, AuditLog::where('action', 'student.move')->where('student_id', $this->kid->id)->count());

        // La cuenta nueva pasa una vez por la bienvenida y después la ve en su app; la anterior ya no.
        $this->actingAs($to)->get('/app')->assertRedirect('/app/bienvenida');
        $this->actingAs($to)->post('/app/bienvenida/app')->assertRedirect('/app/bienvenida');
        $this->actingAs($to)->get('/app/bienvenida')->assertRedirect('/app');
        $this->actingAs($to)->get('/app')->assertOk()->assertSee('Lucía');
        $this->actingAs($this->family)->get('/app')->assertDontSee('Lucía');

        // A una cuenta que ya existe, sin email.
        Mail::fake();
        $this->actingAs($this->admin)->post($url, ['email' => 'familia@example.com', 'is_self' => 1, 'notify' => 0])
            ->assertSessionHas('ok', fn ($m) => str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame([$this->family->id, true], [$this->kid->refresh()->guardian_id, $this->kid->is_self]);
        Mail::assertNothingSent();
    }
}
