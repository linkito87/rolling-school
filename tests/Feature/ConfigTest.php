<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\Setting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ConfigTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        config(['school.superadmin' => 'jefa@example.com']);
        $this->withSession(['confirmed_at' => time()]);

        return User::create(['email' => 'jefa@example.com', 'name' => 'Jefa', 'role' => 'admin']);
    }

    public function test_only_superadmin_changes_config_and_cannot_be_demoted(): void
    {
        $boss = $this->admin();
        $other = User::create(['email' => 'admin2@example.com', 'name' => 'Otro', 'role' => 'admin']);
        $this->actingAs($other)->get('/admin/configuracion')->assertStatus(403);
        $this->actingAs($other)->post('/admin/configuracion/correo', ['mail__host' => 'x'])->assertStatus(403);
        $this->actingAs($other)->get('/admin/cuotas')->assertOk();
        $this->actingAs($other)->post('/admin/equipo/'.$boss->id.'/rol', ['role' => 'member'])->assertSessionHas('error');
        $this->assertTrue($boss->refresh()->isAdmin());
    }

    public function test_sensitive_actions_require_recent_confirmation(): void
    {
        config(['school.superadmin' => 'jefa@example.com']);
        $boss = User::create(['email' => 'jefa@example.com', 'name' => 'Jefa', 'role' => 'admin']);
        $this->actingAs($boss)->withSession(['confirmed_at' => time() - 3600])
            ->post('/admin/configuracion/correo', ['mail__host' => 'x'])->assertRedirect('/cuenta/confirmar');
        $this->actingAs($boss)->get('/cuenta/confirmar')->assertOk()->assertSee('Enviarme un código')->assertDontSee('envíalo de nuevo');

        // Pedido el código, se puede volver a pedir: llega uno nuevo y el anterior deja de valer.
        Mail::fake();
        $this->post('/cuenta/confirmar/enviar')->assertRedirect('/cuenta/confirmar')->assertSessionHas('ok', 'Te hemos enviado un código a jefa@example.com.');
        $this->get('/cuenta/confirmar')->assertOk()->assertSee('envíalo de nuevo')->assertSee('action="/cuenta/confirmar/enviar"', false);
        $this->post('/cuenta/confirmar/enviar')->assertRedirect('/cuenta/confirmar')
            ->assertSessionHas('ok', 'Te hemos enviado un código nuevo a jefa@example.com. El anterior ya no vale.');
        $codes = Mail::sent(OtpMail::class)->map->code->values();
        $this->assertCount(2, $codes);
        $this->post('/cuenta/confirmar/codigo', ['code' => $codes[1]])->assertRedirect()->assertSessionHas('ok', 'Identidad confirmada.');
    }

    public function test_admin_saves_smtp_and_secret_is_encrypted(): void
    {
        $admin = $this->admin();
        foreach (array_keys(Settings::GROUPS) as $g) {
            $this->actingAs($admin)->get('/admin/configuracion?tab='.$g)->assertOk();
        }
        $this->actingAs($admin)->post('/admin/configuracion/correo', [
            'mail__mailer' => 'smtp', 'mail__host' => 'smtp.example.com', 'mail__port' => '465',
            'mail__scheme' => 'smtps', 'mail__username' => 'u@example.com', 'mail__password' => 's3cret',
            'mail__from_address' => 'escuela@example.com', 'mail__from_name' => 'Rolling School',
        ])->assertRedirect('/admin/configuracion?tab=correo');

        $this->assertSame('smtp.example.com', config('mail.mailers.smtp.host'));
        $this->assertSame('s3cret', config('mail.mailers.smtp.password'));
        $this->assertNotSame('s3cret', Setting::find('mail.password')->value);

        // Vacío = se mantiene la contraseña
        $this->actingAs($admin)->post('/admin/configuracion/correo', ['mail__mailer' => 'log', 'mail__password' => '']);
        Settings::apply();
        $this->assertSame('s3cret', config('mail.mailers.smtp.password'));
        $this->assertSame('log', config('mail.default'));
        $this->actingAs($admin)->get('/admin/configuracion?tab=correo')->assertDontSee('s3cret');

        $this->actingAs($admin)->post('/admin/configuracion/correo/prueba')->assertSessionHas('ok');
    }

    public function test_analytics_ids_are_validated(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/configuracion/analitica', ['analytics__gtm' => '<script>'])
            ->assertSessionHasErrors('analytics__gtm');
        $this->actingAs($admin)->post('/admin/configuracion/analitica', ['analytics__gtm' => 'GTM-ABC1234', 'analytics__consent' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame('GTM-ABC1234', config('school.analytics.gtm'));
    }

    public function test_non_admin_cannot_open_config(): void
    {
        $u = User::create(['email' => 'socio@example.com', 'name' => 'Socio']);
        $this->actingAs($u)->get('/admin/configuracion')->assertStatus(403);
    }
}
