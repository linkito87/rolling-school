<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ConfigTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create(['email' => 'jefa@example.com', 'name' => 'Jefa', 'role' => 'admin']);
    }

    public function test_admin_saves_smtp_and_secret_is_encrypted(): void
    {
        $admin = $this->admin();
        foreach (array_keys(\App\Support\Settings::GROUPS) as $g) {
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
