<?php

namespace Tests\Feature;

use App\Http\Middleware\SiteLock;
use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Web cerrada con contraseña («Acceso privado») y entrada con código: la contraseña se pide una vez por navegador. */
class GateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['school.site_lock' => true, 'school.site_lock_hash' => password_hash('pista', PASSWORD_BCRYPT, ['cost' => 4])]);
    }

    /** Escribe la contraseña de acceso y devuelve el valor de la cookie del navegador. */
    private function openGate(string $next = '/entrar'): string
    {
        $res = $this->post('/acceso', ['password' => 'pista', 'next' => $next]);
        $res->assertOk()->assertSee('Abriendo…')->assertSee('url='.$next, false);
        $cookie = $res->getCookie(SiteLock::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertSame(0, $cookie->getExpiresTime(), 'Dura hasta cerrar el navegador.');
        $this->assertTrue($cookie->isHttpOnly());

        return $cookie->getValue();
    }

    /** Pide el código para un email y lo devuelve. */
    private function codeFor(string $email): string
    {
        $this->post('/entrar', ['email' => $email])->assertRedirect('/entrar/codigo');
        $code = '';
        Mail::assertSent(OtpMail::class, function (OtpMail $mail) use (&$code) {
            $code = $mail->code;

            return true;
        });

        return $code;
    }

    public function test_the_gate_asks_for_the_password_and_remembers_the_browser(): void
    {
        $this->get('/entrar')->assertStatus(401)->assertSee('Contraseña de acceso')->assertSee('value="/entrar"', false);
        $this->post('/acceso', ['password' => 'otra', 'next' => '/entrar'])->assertRedirect();
        $this->assertNull(session('site_unlocked'));

        $gate = $this->openGate();

        // Sesión nueva (caducada, cerrada…) en otro navegador: se pide.
        $this->flushSession();
        $this->get('/entrar')->assertStatus(401);
        // En el mismo navegador, con su cookie, no se vuelve a pedir.
        $this->flushSession();
        $this->withCookie(SiteLock::COOKIE, $gate)->get('/entrar')->assertOk()->assertDontSee('Contraseña de acceso');
    }

    public function test_a_blocked_form_post_does_not_come_back_to_a_post_only_url(): void
    {
        $this->post('/entrar/codigo', ['code' => '123456'])->assertStatus(401)->assertSee('name="next" value="/"', false);
        $this->getJson('/api/descuento?code=X')->assertStatus(401);
    }

    public function test_changing_the_password_closes_the_gate_again(): void
    {
        $gate = $this->openGate();
        $this->flushSession();
        config(['school.site_lock_hash' => password_hash('nueva', PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->withCookie(SiteLock::COOKIE, $gate)->get('/entrar')->assertStatus(401);
    }

    public function test_logging_in_and_out_never_brings_the_gate_back(): void
    {
        $user = User::create(['email' => 'marta@example.com', 'name' => 'Marta', 'role' => 'member']);
        $gate = $this->openGate('/app');
        $this->flushSession();
        $this->withCookie(SiteLock::COOKIE, $gate);

        $this->get('/app')->assertRedirect('/entrar?next=%2Fapp');
        $this->get('/entrar?next=%2Fapp')->assertOk();
        $code = $this->codeFor('marta@example.com');

        // Con el código se responde con una página (no una redirección) que lleva sola a la app.
        $this->post('/entrar/codigo', ['code' => $code])->assertOk()->assertSee('Entrando…')->assertSee('url=/app', false);
        $this->assertAuthenticatedAs($user);
        // Un segundo envío del mismo código (doble toque) no saca a nadie.
        $this->post('/entrar/codigo', ['code' => $code])->assertOk()->assertSee('url=/app', false);
        $this->get('/app')->assertStatus(200);

        // Al salir se cierra la sesión, no la web.
        $this->post('/salir')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/entrar')->assertOk()->assertDontSee('Contraseña de acceso');
    }
}
