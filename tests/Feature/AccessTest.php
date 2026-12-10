<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\AuditLog;
use App\Models\ClassGroup;
use App\Models\Passkey;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Ficha del alumno: enlace de acceso, ver su app, passkeys y los botones de guardar / guardar y avisar. */
class AccessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Marta', 'role' => 'member']);
        $this->student = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez',
            'birthdate' => '2015-01-01', 'modality' => 'clasico', 'status' => 'active']);
    }

    private function confirmed(): array
    {
        return ['confirmed_at' => time()];
    }

    public function test_student_page_shows_tabs_and_access_actions(): void
    {
        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->student->id.'?tab=acceso')->assertOk()
            ->assertSee('Cuota y pagos')->assertSee('Acceso a la app')->assertSee('Enviar enlace de acceso')->assertSee('Ver su app')
            ->assertSee('Guardar y avisar por email');
    }

    public function test_login_link_works_once_and_expires(): void
    {
        $this->actingAs($this->admin)->post('/admin/titulares/'.$this->family->id.'/enlace')->assertRedirect();
        $url = null;
        Mail::assertSent(Notice::class, function ($m) use (&$url) {
            $url = $m->url;

            return $m->hasTo('familia@example.com');
        });
        $this->assertMatchesRegularExpression('#/entrar/enlace/[a-f0-9]{48}$#', $url);
        $this->assertSame(1, AuditLog::where('action', 'access.link')->count());
        $path = parse_url($url, PHP_URL_PATH);

        auth()->logout();
        // El GET solo enseña un botón (los antivirus del correo abren los enlaces).
        $this->get($path)->assertOk()->assertSee('Entrar');
        $this->assertGuest();
        // Entra con una página de paso (no una redirección) que lleva sola a la app.
        $this->post($path)->assertOk()->assertSee('Entrando…')->assertSee('url=/app', false)->assertSee('href="/app"', false);
        $this->assertAuthenticatedAs($this->family);

        auth()->logout();
        $this->post($path)->assertRedirect();
        $this->assertGuest();

        // Caducado
        $this->actingAs($this->admin)->post('/admin/titulares/'.$this->family->id.'/enlace');
        $last = Mail::sent(Notice::class)->last()->url;
        auth()->logout();
        Carbon::setTestNow(now()->addHours(49));
        $this->post(parse_url($last, PHP_URL_PATH))->assertRedirect();
        $this->assertGuest();
    }

    public function test_impersonation_is_read_only_and_returns_to_admin(): void
    {
        $back = '/admin/alumnos/'.$this->student->id.'?tab=acceso';
        $this->actingAs($this->admin)->from($back)->post('/admin/titulares/'.$this->family->id.'/ver')->assertRedirect('/app');
        $this->assertAuthenticatedAs($this->family);
        $this->assertSame(1, AuditLog::where('action', 'impersonate')->count());

        $this->get('/app')->assertOk()->assertSee('Volver al administrador')->assertSee('Vista de');
        // No puede cambiar nada mientras mira
        $this->withSession(['confirmed_at' => time()])->post('/app/perfil', ['name' => 'Otro'])->assertSessionHas('error');
        $this->assertSame('Marta', $this->family->fresh()->name);

        $this->post('/volver-admin')->assertRedirect($back);
        $this->assertAuthenticatedAs($this->admin);
        $this->get('/app')->assertDontSee('Volver al administrador');
    }

    public function test_staff_cannot_be_impersonated_or_sent_links(): void
    {
        $monitor = User::create(['email' => 'monitor@example.com', 'name' => 'Moni', 'role' => 'monitor']);
        $this->actingAs($this->admin)->post('/admin/titulares/'.$monitor->id.'/ver')->assertForbidden();
        $this->actingAs($this->admin)->post('/admin/titulares/'.$monitor->id.'/enlace')->assertForbidden();
        $this->assertAuthenticatedAs($this->admin);
    }

    public function test_admin_can_remove_a_passkey(): void
    {
        $k = Passkey::create(['user_id' => $this->family->id, 'name' => 'iPhone', 'credential_id' => 'abc', 'public_key' => 'pk', 'sign_count' => 0]);
        $this->actingAs($this->admin)->post('/admin/titulares/'.$this->family->id.'/passkeys/'.$k->id.'/quitar')->assertSessionHas('ok');
        $this->assertSame(0, Passkey::count());
        $this->assertSame(1, AuditLog::where('action', 'passkey.revoke')->count());
    }

    public function test_save_or_save_and_notify_buttons(): void
    {
        $g = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10]);
        $url = '/admin/alumnos/'.$this->student->id.'/grupos';
        $this->actingAs($this->admin)->post($url, ['groups' => [$g->id], 'notify' => '0'])->assertSessionHas('ok');
        Mail::assertNothingSent();
        $this->actingAs($this->admin)->post($url, ['groups' => [$g->id], 'notify' => '1'])->assertSessionHas('ok');
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('familia@example.com'));
    }

    public function test_team_is_split_and_members_can_be_edited(): void
    {
        $this->actingAs($this->admin)->post('/admin/equipo', ['name' => 'Laura', 'email' => 'laura@example.com', 'phone' => '600', 'role' => 'monitor', 'notify' => '0'])->assertSessionHas('ok');
        Mail::assertNothingSent();
        $laura = User::where('email', 'laura@example.com')->first();
        $this->assertSame(['monitor', '600'], [$laura->role, $laura->phone]);
        $this->actingAs($this->admin)->get('/admin/equipo')->assertOk()->assertSee('Monitores')->assertSee('Administradores')->assertSee('Añadir monitor')->assertSee('Añadir administrador');

        $this->actingAs($this->admin)->post('/admin/equipo/'.$laura->id, ['name' => 'Laura Gil', 'email' => 'laura.gil@example.com', 'role' => 'admin'])->assertSessionHas('ok');
        $laura->refresh();
        $this->assertSame(['Laura Gil', 'laura.gil@example.com', 'admin'], [$laura->name, $laura->email, $laura->role]);
        $this->assertSame(1, AuditLog::where('action', 'team.edit')->count());

        // Nadie se cambia el rol a sí mismo, ni se edita a una familia desde Equipo
        $this->actingAs($this->admin)->post('/admin/equipo/'.$this->admin->id, ['name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'monitor']);
        $this->assertSame('admin', $this->admin->fresh()->role);
        $this->actingAs($this->admin)->post('/admin/equipo/'.$this->family->id, ['name' => 'X', 'email' => 'x@example.com'])->assertNotFound();
    }
}
