<?php

namespace Tests\Feature;

use App\Models\ClassGroup;
use App\Models\MailLog;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing;
use App\Services\LoginService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Buscador global y pestaña Historial de la ficha. */
class SearchHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $family = User::create(['email' => 'marta@example.com', 'name' => 'Marta García', 'role' => 'member', 'phone' => '600 11 22 33']);
        $this->student = Student::create(['guardian_id' => $family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico',
            'status' => 'active', 'document_number' => '12345678Z']);
        Subscription::create(['student_id' => $this->student->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active']);
        $p = Payment::create(['token' => str_repeat('a', 32), 'number' => 'R2026-000007', 'user_id' => $family->id, 'kind' => 'renewal', 'amount_cents' => 5000,
            'status' => 'paid', 'paid_at' => now(), 'method' => 'efectivo']);
        $p->items()->create(['student_id' => $this->student->id, 'kind' => 'period', 'description' => 'Cuota Lucía · diciembre 2026', 'amount_cents' => 5000]);
    }

    public function test_search_finds_students_accounts_receipts_and_classes(): void
    {
        ClassGroup::create(['modality' => 'clasico', 'weekday' => 2, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $this->actingAs($this->admin)->get('/admin/buscar?q=Luc')->assertOk()->assertSee('Lucía Pérez')->assertSee('Alumnos');
        $this->actingAs($this->admin)->get('/admin/buscar?q=60011')->assertOk()->assertSee('Marta García')->assertSee('Cuentas');
        $this->actingAs($this->admin)->get('/admin/buscar?q=000007')->assertOk()->assertSee('R2026-000007');
        $this->actingAs($this->admin)->get('/admin/buscar?q=martes')->assertOk()->assertSee('Martes 18:00');
        $this->actingAs($this->admin)->get('/admin/buscar?q=12345678')->assertOk()->assertSee('Lucía Pérez');
        $this->actingAs($this->admin)->get('/admin/buscar?q=zzzz')->assertOk()->assertSee('Nada con');
        $this->actingAs($this->admin)->getJson('/admin/buscar?q=luc')->assertOk()->assertJsonPath('groups.0.title', 'Alumnos')
            ->assertJsonPath('groups.0.items.0.url', '/admin/alumnos/'.$this->student->id);
        $this->actingAs(User::find($this->student->guardian_id))->get('/admin/buscar?q=luc')->assertForbidden();
    }

    public function test_student_history_mixes_changes_payments_and_emails(): void
    {
        $group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $this->actingAs($this->admin)->post('/admin/alumnos/'.$this->student->id.'/grupos', ['groups' => [$group->id], 'notify' => 0])->assertRedirect();
        MailLog::create(['user_id' => $this->student->guardian_id, 'email' => 'marta@example.com', 'subject' => 'Pago recibido', 'kind' => 'notice']);

        $this->actingAs($this->admin)->get('/admin/alumnos/'.$this->student->id.'?tab=historial')->assertOk()
            ->assertSee('Historial')->assertSee('Cambia de clase')->assertSee('Lunes 18:00')
            ->assertSee('Pagado: Cuota · 50 €')->assertSee('R2026-000007')->assertSee('Pago recibido')->assertSee('Alta en la plataforma');
        $this->actingAs($this->admin)->get('/admin/titulares/'.$this->student->guardian_id)->assertOk()->assertSee('Emails enviados')->assertSee('Pago recibido');
    }

    public function test_sent_emails_are_logged_without_the_access_code(): void
    {
        config(['mail.default' => 'array']);
        Mail::swap(new MailManager(app())); // envío real con el driver de pruebas (array)
        app(LoginService::class)->sendOtp('marta@example.com', '127.0.0.1');
        app(Billing::class)->notify(User::where('email', 'marta@example.com')->first(), 'Tu clase de prueba', ['Hola']);

        $logs = MailLog::orderBy('id')->get();
        $this->assertSame(['Código de acceso', 'Tu clase de prueba'], $logs->pluck('subject')->all());
        $this->assertSame(['otp', 'notice'], $logs->pluck('kind')->all());
        $this->assertSame($this->student->guardian_id, $logs[1]->user_id);
    }
}
