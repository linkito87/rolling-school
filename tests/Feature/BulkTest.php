<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\LoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Acciones en bloque, alumnos desde la clase, avisos a familias y aviso previo al cobro. */
class BulkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ClassGroup $group;

    /** @var Student[] */
    private array $kids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        foreach ([['Lucía', 'a@example.com', 1, 'pm_1'], ['Pablo', 'b@example.com', 2, null], ['Sara', 'c@example.com', 1, null]] as [$name, $email, $weekly, $pm]) {
            $u = User::create(['email' => $email, 'name' => 'Familia '.$name, 'role' => 'member']);
            $u->forceFill(['stripe_pm_id' => $pm])->save();
            $s = Student::create(['guardian_id' => $u->id, 'first_name' => $name, 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
            Subscription::create(['student_id' => $s->id, 'weekly' => $weekly, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
                'next_charge_on' => '2027-01-05', 'billing_mode' => 'card']);
            $this->kids[$name] = $s;
        }
    }

    private function ids(): array
    {
        return array_map(fn ($s) => $s->id, array_values($this->kids));
    }

    public function test_list_has_quick_filters_sorting_and_bulk_bar(): void
    {
        $this->actingAs($this->admin)->get('/admin/alumnos?orden=cuota&dir=desc')->assertOk()
            ->assertSee('Sin clase fija')->assertSee('Asignar clase y nivel')->assertSee('Pedir tarjeta')->assertSee('aria-sort="descending"', false);
        $this->actingAs($this->admin)->get('/admin/alumnos?nacimiento=no')->assertOk()->assertSee('Lucía');
    }

    public function test_bulk_assigns_class_respecting_each_fee(): void
    {
        $other = ClassGroup::create(['modality' => 'clasico', 'weekday' => 3, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $this->kids['Lucía']->groups()->attach($other->id);   // 1/sem: se sustituye
        $this->kids['Pablo']->groups()->attach($other->id);   // 2/sem: se añade
        $linea = Student::create(['guardian_id' => $this->admin->id, 'first_name' => 'Otro', 'last_name' => 'Línea', 'modality' => 'linea', 'status' => 'active']);

        $this->actingAs($this->admin)->post('/admin/alumnos/bloque', ['action' => 'clase', 'ids' => [...$this->ids(), $linea->id], 'group_id' => $this->group->id])
            ->assertRedirect()->assertSessionHas('ok', fn ($m) => str_contains($m, '3 alumnos añadidos') && str_contains($m, 'Otro Línea') && str_contains($m, 'No se ha enviado ningún email'));
        $this->assertSame([$this->group->id], $this->kids['Lucía']->groups()->pluck('class_groups.id')->all());
        $this->assertCount(2, $this->kids['Pablo']->groups()->get());
        $this->assertSame(0, $linea->groups()->count());
        $this->assertSame(3, AuditLog::where('action', 'student.groups')->whereNotNull('student_id')->count());
        Mail::assertNothingSent();
    }

    public function test_bulk_over_the_whole_filter_and_tags(): void
    {
        $this->actingAs($this->admin)->post('/admin/alumnos/bloque', ['action' => 'etiqueta', 'todos' => 1, 'filtro' => 'q=Luc', 'tag' => 'Exhibición'])->assertRedirect();
        $this->assertTrue($this->kids['Lucía']->refresh()->hasTag('Exhibición'));
        $this->assertFalse($this->kids['Pablo']->refresh()->hasTag('Exhibición'));
        $this->actingAs($this->admin)->post('/admin/alumnos/bloque', ['action' => 'etiqueta', 'ids' => $this->ids(), 'tag' => 'exhibición', 'tag_mode' => 'remove'])->assertRedirect();
        $this->assertNull($this->kids['Lucía']->refresh()->tags);
    }

    public function test_card_request_is_a_draft_until_someone_sends_it(): void
    {
        $this->actingAs($this->admin)->post('/admin/alumnos/bloque', ['action' => 'tarjeta', 'ids' => $this->ids()])->assertRedirect('/admin/avisos/1');
        $b = Broadcast::firstOrFail();
        $this->assertSame(['draft', 'card', 2], [$b->status, $b->kind, $b->total]); // Lucía ya tiene tarjeta
        Mail::assertNothingSent();
        $this->actingAs($this->admin)->get('/admin/avisos/1')->assertOk()->assertSee('Es un borrador')->assertSee('b@example.com')->assertDontSee('a@example.com');

        $this->actingAs($this->admin)->post('/admin/avisos/1/enviar')->assertRedirect();
        Mail::assertNothingSent(); // sale por lotes
        $this->actingAs($this->admin)->postJson('/admin/avisos/1/lote')->assertOk()->assertJson(['status' => 'done', 'sent' => 2, 'total' => 2]);
        Mail::assertSent(Notice::class, 2);
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('b@example.com') && preg_match('#/entrar/enlace/[a-f0-9]{48}\?next=%2Fapp%2Fperfil$#', $m->url) === 1);
        $this->assertSame(1, AuditLog::where('action', 'broadcast.send')->count());
        // Un segundo lote no repite nada.
        $this->actingAs($this->admin)->postJson('/admin/avisos/1/lote')->assertOk();
        Mail::assertSent(Notice::class, 2);
    }

    public function test_access_link_can_land_on_the_card_page(): void
    {
        $url = app(LoginService::class)->issueLink($this->kids['Pablo']->guardian, '/app/perfil');
        $path = parse_url($url, PHP_URL_PATH);
        $this->get($path.'?next=/app/perfil')->assertOk()->assertSee('name="next"', false);
        $this->post($path, ['next' => '/app/perfil'])->assertOk()->assertSee('url=/app/perfil', false);
        $this->post($path, ['next' => 'https://evil.example'])->assertRedirect('/entrar');
    }

    public function test_notice_to_a_class_goes_once_per_account(): void
    {
        $this->kids['Lucía']->groups()->attach($this->group->id);
        $sister = Student::create(['guardian_id' => $this->kids['Lucía']->guardian_id, 'first_name' => 'Ana', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        $sister->groups()->attach($this->group->id);
        $this->kids['Sara']->update(['status' => 'cancelled']);
        $this->kids['Sara']->groups()->attach($this->group->id);

        $this->actingAs($this->admin)->post('/admin/avisos', ['to' => 'clase', 'subject' => 'No hay clase', 'body' => "Hola:\n\nEl lunes no hay clase."])->assertSessionHas('error');
        $this->actingAs($this->admin)->post('/admin/avisos', ['to' => 'clase', 'group_id' => $this->group->id, 'subject' => 'No hay clase', 'body' => "Hola:\n\nEl lunes no hay clase."])
            ->assertRedirect('/admin/avisos/1');
        $b = Broadcast::firstOrFail();
        $this->assertSame(1, $b->total);
        $this->assertSame(['Hola:', 'El lunes no hay clase.'], $b->lines());

        $this->actingAs($this->admin)->post('/admin/avisos/1/prueba')->assertRedirect();
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('admin@example.com'));
        $this->actingAs($this->admin)->post('/admin/avisos/1/descartar')->assertRedirect('/admin/avisos');
        $this->assertSoftDeleted($b);
        $this->actingAs($this->admin)->get('/admin/avisos')->assertOk()->assertDontSee('No hay clase');
        $this->actingAs($this->admin)->get('/admin/avisos?tab=emails')->assertOk()->assertSee('Emails enviados');
    }

    public function test_students_are_added_and_removed_from_the_class_page(): void
    {
        $this->actingAs($this->admin)->get('/admin/clases/'.$this->group->id)->assertOk()->assertSee('Añadir alumnos')->assertSee('Próximas fechas')->assertSee('Lucía Pérez');
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->group->id.'/alumnos', ['ids' => [$this->kids['Lucía']->id, $this->kids['Sara']->id], 'notify' => 1])
            ->assertRedirect('/admin/clases/'.$this->group->id.'?tab=alumnos');
        $this->assertSame(2, $this->group->students()->count());
        Mail::assertSent(Notice::class, 2);
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->group->id.'/alumnos/'.$this->kids['Sara']->id.'/quitar')->assertRedirect();
        $this->assertSame(1, $this->group->students()->count());
        $this->actingAs($this->admin)->post('/admin/clases/'.$this->group->id.'/alumnos', [])->assertSessionHasErrors('ids');
    }

    public function test_fees_page_says_what_will_happen_and_prepares_the_card_notice(): void
    {
        $this->kids['Sara']->subscription->update(['billing_mode' => 'manual']);
        $this->actingAs($this->admin)->get('/admin/cuotas')->assertOk()->assertSee('Se cobrarán solas')->assertSee('Fallará: sin tarjeta')
            ->assertSee('Preparar aviso a 1 cuenta sin tarjeta')->assertSee('Pendiente, pago en la escuela');
        $this->actingAs($this->admin)->post('/admin/cuotas/aviso-tarjeta')->assertRedirect('/admin/avisos/1');
        $this->assertSame(['draft', 1], [Broadcast::first()->status, Broadcast::first()->total]);
        Mail::assertNothingSent();
    }
}
