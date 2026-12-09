<?php

namespace Tests\Feature;

use App\Mail\Notice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use App\Services\Alerts;
use App\Services\Billing;
use App\Services\TeamNotifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-09 10:00:00');
        $this->admin = User::create(['email' => 'jefa@example.com', 'name' => 'Jefa', 'role' => 'admin']);
    }

    private function paidFamily(string $email = 'familia@example.com'): array
    {
        $user = User::create(['email' => $email, 'name' => 'Marta García']);
        $s = Student::create(['guardian_id' => $user->id, 'first_name' => '=HYPERLINK("x")', 'last_name' => 'García',
            'birthdate' => '2015-01-01', 'modality' => 'clasico', 'status' => 'pending_payment']);
        $billing = app(Billing::class);
        $billing->subscribe($s, 1, 'mensual');
        $p = $billing->createSignupPayment($user, [$s], true);
        $billing->markPaid($p, null, 'efectivo');

        return [$user, $s->refresh(), $p->refresh()];
    }

    public function test_signup_notifies_team_and_alerts_list_unprocessed_fees(): void
    {
        [$user, $s] = $this->paidFamily();
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('jefa@example.com') && str_contains($m->heading, 'Nueva inscripción'));

        // Pasa el día de cobro sin que se ejecute la tarea: aparece como «sin procesar».
        Carbon::setTestNow('2027-01-07 10:00:00');
        $keys = array_column(Alerts::all(), 'count', 'key');
        $this->assertSame(1, $keys['unprocessed']);
        $this->assertSame(1, $keys['no_card']);

        $this->actingAs($this->admin)->get('/admin/cuotas')->assertOk()->assertSee('Marta García');
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Cuotas vencidas sin procesar');

        // Al cobrar sin tarjeta falla, avisa al equipo y deja de estar «sin procesar».
        app(Billing::class)->runRenewals();
        $this->assertSame(0, Alerts::unprocessed()->count());
        $this->assertSame(1, Payment::where('status', 'failed')->count());
        Mail::assertSent(Notice::class, fn ($m) => $m->hasTo('jefa@example.com') && str_contains($m->heading, 'Cobro rechazado'));
        $this->assertTrue(TeamNotifier::digest());
    }

    public function test_exports_are_xlsx_and_text_is_not_a_formula(): void
    {
        [$user, $s] = $this->paidFamily();
        foreach (['/admin/alumnos?export=xlsx', '/admin/alumnos?export=xlsx&de=titulares', '/admin/pagos?export=xlsx',
            '/admin/clases?export=xlsx', '/admin/cuotas?export=xlsx', '/admin/exportar/asistencia?mes=2026-12', '/admin/exportar/ausencias'] as $url) {
            $r = $this->actingAs($this->admin)->get($url);
            $r->assertOk();
            $this->assertStringContainsString('spreadsheetml', $r->headers->get('Content-Type'), $url);
        }
        $file = $this->actingAs($this->admin)->get('/admin/alumnos?export=xlsx')->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($file);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringNotContainsString('<f>', $sheet);
    }

    public function test_student_filters(): void
    {
        [$user, $s] = $this->paidFamily();
        $this->actingAs($this->admin)->get('/admin/alumnos?grupo=none&tarjeta=no&edad=menor&plan=mensual&clases=1')
            ->assertOk()->assertSee('García');
        $this->actingAs($this->admin)->get('/admin/alumnos?edad=adulto')->assertOk()->assertDontSee('HYPERLINK');
    }
}
