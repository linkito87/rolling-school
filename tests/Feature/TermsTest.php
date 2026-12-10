<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Price;
use App\Models\Student;
use App\Models\User;
use App\Services\Billing;
use App\Support\Terms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TermsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Terms::flush();
        config(['services.stripe.secret' => 'sk_test_x', 'services.stripe.key' => 'pk_test_x']);
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia', 'role' => 'member', 'welcomed_at' => now()]);
        Price::updateOrCreate(['modality' => 'clasico', 'weekly' => 1, 'period' => 'mensual'], ['amount_cents' => 5000]);
        Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'García', 'modality' => 'clasico', 'status' => 'active']);
    }

    private function upload(bool $reaccept = false)
    {
        return $this->actingAs($this->admin)->post('/admin/ajustes/condiciones', [
            'file' => UploadedFile::fake()->create('condiciones.pdf', 20, 'application/pdf'), 'reaccept' => $reaccept ? '1' : null,
        ]);
    }

    public function test_admin_uploads_pdf_and_it_opens_inline(): void
    {
        $this->upload()->assertSessionHas('ok');
        Terms::flush();
        $this->assertNotNull(Terms::version());

        $this->get('/condiciones')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertSessionHas('terms_opened', Terms::version());
        $this->actingAs($this->admin)->get('/admin/ajustes')->assertSee('condiciones.pdf')->assertSee('1 cuenta activa aún no las ha');
    }

    public function test_app_is_blocked_until_terms_are_opened_and_accepted(): void
    {
        $this->upload();
        Terms::flush();

        $this->actingAs($this->family)->get('/app/clases')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/condiciones')->assertRedirect('/app/bienvenida');
        $this->actingAs($this->family)->get('/app/bienvenida')->assertOk()->assertSee('Abrir y leer')->assertSee('disabled', false)
            ->assertDontSee('tabbar', false);

        // Sin abrirlas no vale marcar la casilla.
        $this->actingAs($this->family)->post('/app/condiciones', ['terms' => '1'])->assertSessionHasErrors('terms');
        $this->assertNull($this->family->fresh()->terms_accepted_at);

        $this->actingAs($this->family)->get('/condiciones')->assertOk();
        $this->actingAs($this->family)->post('/app/condiciones', ['terms' => '1'])->assertRedirect('/app/bienvenida');
        $this->assertSame(Terms::version(), $this->family->fresh()->terms_version);
        $this->assertSame(1, AuditLog::where('action', 'terms.accept')->count());
        // Ya no queda nada pendiente: vuelve a la pantalla que quería abrir.
        $this->actingAs($this->family)->get('/app/bienvenida')->assertRedirect('/app/clases');
        $this->actingAs($this->family)->get('/app')->assertOk();
    }

    public function test_new_version_asks_again_only_when_requested(): void
    {
        $this->upload();
        Terms::flush();
        Terms::accept($this->family);

        $this->travel(2)->seconds();
        $this->upload(false);
        Terms::flush();
        $this->assertFalse(Terms::pending($this->family->fresh()));

        $this->travel(2)->seconds();
        $this->upload(true);
        Terms::flush();
        $this->assertTrue(Terms::pending($this->family->fresh()));
    }

    public function test_payment_link_asks_for_terms_before_paying(): void
    {
        $this->upload();
        Terms::flush();
        $payment = app(Billing::class)->createSignupPayment($this->family, [$this->family->students()->first()], true);

        $this->get('/pago/'.$payment->token)->assertOk()->assertSee('Antes de pagar')->assertDontSee('data-stripe="pay"', false);
        $this->postJson('/api/pago/'.$payment->token.'/intent')->assertStatus(409);

        $this->post('/pago/'.$payment->token.'/condiciones', ['terms' => '1'])->assertSessionHasErrors('terms');
        $this->get('/condiciones');
        $this->post('/pago/'.$payment->token.'/condiciones', ['terms' => '1'])->assertRedirect('/pago/'.$payment->token);
        $this->get('/pago/'.$payment->token)->assertDontSee('Antes de pagar')->assertSee('data-stripe="pay"', false);
    }

    public function test_online_signup_needs_terms_opened(): void
    {
        $this->upload();
        Terms::flush();
        auth()->logout();
        $form = [
            'name' => 'Ana', 'email' => 'ana@example.com', 'phone' => '600000000', 'terms' => '1',
            'students' => [['self' => '1', 'first_name' => 'Ana', 'last_name' => 'Ruiz', 'birthdate' => '1990-01-01', 'modality' => 'clasico', 'weekly' => '1', 'period' => 'mensual']],
        ];
        $this->post('/inscripcion', $form)->assertSessionHasErrors('terms');
        $this->get('/condiciones');
        $this->post('/inscripcion', $form)->assertRedirect();
        $this->assertSame(Terms::version(), User::where('email', 'ana@example.com')->first()->terms_version);
    }
}
