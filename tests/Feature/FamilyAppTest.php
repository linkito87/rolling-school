<?php

namespace Tests\Feature;

use App\Models\ClassGroup;
use App\Models\Student;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** La app de familias: la próxima clase arriba, avisar una ausencia, recuperarla, cuotas y cuenta. */
class FamilyAppTest extends TestCase
{
    use RefreshDatabase;

    private User $family;

    private Student $lucia;

    private Student $pablo;

    private ClassGroup $monday;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00'); // jueves
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Marta García', 'role' => 'member', 'welcomed_at' => now()]);
        $this->lucia = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'active']);
        $this->pablo = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Pablo', 'last_name' => 'Pérez', 'modality' => 'linea', 'status' => 'active']);
        foreach ([$this->lucia, $this->pablo] as $s) {
            Subscription::create(['student_id' => $s->id, 'weekly' => 1, 'period' => 'mensual', 'amount_cents' => 5000, 'status' => 'active',
                'current_period_start' => '2026-12-01', 'current_period_end' => '2026-12-31', 'next_charge_on' => '2027-01-05', 'billing_mode' => 'manual']);
        }
        $this->monday = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true, 'location' => 'Pista principal']);
        $friday = ClassGroup::create(['modality' => 'linea', 'weekday' => 5, 'starts_at' => '17:00', 'ends_at' => '18:00', 'capacity' => 10, 'active' => true]);
        $this->monday->students()->attach($this->lucia->id);
        $friday->students()->attach($this->pablo->id);
    }

    public function test_home_puts_the_next_class_of_the_account_first(): void
    {
        // Pablo tiene clase mañana viernes y Lucía el lunes: arriba va la de Pablo y cada uno enseña las suyas.
        $this->actingAs($this->family)->get('/app')->assertOk()
            ->assertSee('Hola, Marta')->assertSee('Jueves, 10 de diciembre')
            ->assertSee('Próxima clase de Pablo')->assertSee('Mañana')->assertSee('17:00–18:00')
            ->assertSeeInOrder(['Lucía', '18:00–19:00', 'Pista principal', 'Pablo'])
            ->assertSee('No tienes clases por recuperar')->assertSee('Próximo cobro el 5 ene 2027')
            ->assertSee('light.css', false);
    }

    public function test_an_absence_is_reported_and_then_recovered(): void
    {
        $this->actingAs($this->family)->get('/app/clases')->assertOk()
            ->assertSee('No puedo ir')->assertSee('Este mes no has avisado ninguna ausencia')->assertSee('Cómo funciona')
            ->assertSee('No se envía ningún email.');

        $this->post('/app/clases/'.$this->lucia->id.'/cancelar', ['group' => $this->monday->id, 'date' => '2026-12-14'])->assertSessionHas('ok');
        $absence = $this->lucia->absences()->firstOrFail();

        $this->get('/app/clases')->assertOk()->assertSee('Por recuperar')->assertSee('Sí que iré')->assertSee('Has usado 1 de');
        // Con una sola clase pendiente, el atajo de Inicio lleva directo a elegir cuándo recuperarla.
        $this->get('/app')->assertOk()->assertSee('Tienes 1 clase por recuperar')->assertSee('/app/recuperar/'.$absence->id, false);
        $this->get('/app/recuperar/'.$absence->id)->assertOk()->assertSee('Recuperar una clase')->assertSee('En lugar de la clase del lunes 14 dic de Lucía');
        Mail::assertNothingSent();
    }

    public function test_payments_account_and_access_screens_open(): void
    {
        $this->actingAs($this->family)->get('/app/pagos')->assertOk()
            ->assertSee('Vuestras cuotas')->assertSee('1 clase a la semana, mensual')->assertSee('Todavía no hay pagos');
        $this->get('/app/perfil')->assertOk()
            ->assertSee('Mi cuenta')->assertSee('Cómo entras en la app')->assertSee('Lucía Pérez')->assertSee('Apuntar a otro alumno');
        $this->get('/cuenta/seguridad')->assertOk()->assertSee('Cómo entras en la app')->assertSee('/app/perfil', false);
    }

    public function test_monitor_app_shares_the_light_theme(): void
    {
        $monitor = User::create(['email' => 'monitor@example.com', 'name' => 'Moni', 'role' => 'monitor']);
        $this->actingAs($monitor)->get('/monitor')->assertOk()->assertSee('light.css', false)->assertSee('pwa--light pwa--monitor', false);
    }
}
