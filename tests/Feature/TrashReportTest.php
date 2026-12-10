<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Discount;
use App\Models\Holiday;
use App\Models\Level;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Papelera (recuperar lo eliminado) e informe de ingresos para la gestoría. */
class TrashReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $family;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->admin = User::create(['email' => 'admin@example.com', 'name' => 'Admin', 'role' => 'admin']);
        $this->family = User::create(['email' => 'familia@example.com', 'name' => 'Familia Pérez', 'role' => 'member', 'tax_id' => '12345678Z']);
    }

    private function payment(array $attrs, string $kind = 'period'): Payment
    {
        $p = Payment::create($attrs + ['token' => bin2hex(random_bytes(8)), 'user_id' => $this->family->id, 'kind' => 'renewal', 'status' => 'paid']);
        $p->items()->create(['kind' => $kind, 'amount_cents' => $p->amount_cents, 'description' => $kind === 'period' ? 'Cuota Lucía' : 'Matrícula Lucía']);

        return $p;
    }

    public function test_trash_lists_and_restores_everything_that_was_deleted(): void
    {
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('La papelera está vacía');

        $kid = Student::create(['guardian_id' => $this->family->id, 'first_name' => 'Lucía', 'last_name' => 'Pérez', 'modality' => 'clasico', 'status' => 'cancelled']);
        $group = ClassGroup::create(['modality' => 'clasico', 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $other = ClassGroup::create(['modality' => 'clasico', 'weekday' => 2, 'starts_at' => '18:00', 'ends_at' => '19:00', 'capacity' => 10, 'active' => true]);
        $level = Level::create(['name' => 'Competición', 'position' => 9]);
        $discount = Discount::create(['name' => 'Hermanos', 'percent' => 10]);
        $draft = Broadcast::create(['kind' => 'notice', 'subject' => 'Exhibición de Navidad', 'body' => 'Hola', 'audience' => 'Todos', 'status' => 'draft', 'total' => 3]);
        $holiday = Holiday::create(['name' => 'Puente', 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14']);
        $past = Holiday::create(['name' => 'Ya pasó', 'starts_on' => '2026-11-02', 'ends_on' => '2026-11-02']);
        foreach ([$kid, $other, $level, $discount, $draft, $holiday, $past] as $m) {
            $m->delete();
        }
        $void = $this->payment(['amount_cents' => 5000, 'status' => 'void']);

        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('Lucía Pérez')->assertSee('Competición')->assertSee('Hermanos')
            ->assertSee('Exhibición de Navidad')->assertSee('Puente')->assertDontSee('Ya pasó')->assertSee('Pagos anulados')->assertSee('Reabrir');

        $post = fn (string $type, int $id) => $this->actingAs($this->admin)->post('/admin/papelera/'.$type.'/'.$id.'/restaurar');
        $post('alumnos', $kid->id)->assertRedirect('/admin/alumnos/'.$kid->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'Sigue de baja'));
        $this->assertSame('cancelled', Student::findOrFail($kid->id)->status);
        $post('clases', $other->id)->assertRedirect('/admin/clases/'.$other->id);
        $post('niveles', $level->id)->assertSessionHas('ok');
        $post('descuentos', $discount->id)->assertSessionHas('ok');
        $post('avisos', $draft->id)->assertRedirect('/admin/avisos/'.$draft->id);
        $this->assertNotNull(Level::find($level->id));
        $this->assertNotNull(Discount::find($discount->id));
        $this->assertSame('draft', Broadcast::findOrFail($draft->id)->status);

        // El festivo recuperado vuelve a dejar sin clase ese lunes.
        $post('festivos', $holiday->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'Puente'));
        $session = ClassSession::where('class_group_id', $group->id)->where('date', '2026-12-14')->firstOrFail();
        $this->assertTrue($session->cancelled);
        $this->assertSame($holiday->id, $session->holiday_id);

        // El pago anulado vuelve a estar pendiente; no se cobra ni se envía nada.
        $post('pagos', $void->id)->assertRedirect('/admin/pagos/'.$void->id)->assertSessionHas('ok', fn ($m) => str_contains($m, 'pendiente de cobro'));
        $this->assertSame('pending', $void->refresh()->status);
        Mail::assertNothingSent();

        $this->assertSame(7, AuditLog::whereIn('action', ['student.restore', 'group.restore', 'level.restore', 'discount.restore', 'broadcast.restore', 'holiday.restore', 'payment.reopen'])->count());
        $post('alumnos', $kid->id)->assertNotFound();
        $post('cosas', 1)->assertNotFound();
        $this->actingAs($this->admin)->get('/admin/papelera')->assertOk()->assertSee('La papelera está vacía');
    }

    public function test_income_report_by_month_method_and_concept(): void
    {
        $this->payment(['amount_cents' => 5000, 'paid_at' => '2026-10-05 09:00', 'method' => 'visa', 'number' => 'RS-2026-0001']);
        $this->payment(['amount_cents' => 2000, 'paid_at' => '2026-10-06 09:00', 'method' => 'efectivo', 'number' => 'RS-2026-0002'], 'enrollment');
        $this->payment(['amount_cents' => 5000, 'paid_at' => '2026-11-05 09:00', 'method' => 'visa', 'number' => 'RS-2026-0003',
            'refunded_cents' => 1000, 'refunded_at' => '2026-12-02 10:00', 'refund_reason' => 'Clase suspendida']);
        $this->payment(['amount_cents' => 9900, 'paid_at' => '2025-12-05 09:00', 'method' => 'visa', 'number' => 'RS-2025-0001']); // otro año
        $this->payment(['amount_cents' => 7700, 'status' => 'pending']);                                                     // sin cobrar

        $this->actingAs($this->admin)->get('/admin/informes?anio=2026')->assertOk()
            ->assertSee('Año 2026')->assertSee('120 €')->assertSee('110 €')->assertSee('Tarjeta')->assertSee('Efectivo')
            ->assertSee('Matrículas')->assertSee('Cuotas')->assertSee('Clase suspendida')->assertSee('Todos los recibos en PDF (3)')->assertDontSee('99 €');

        // Un trimestre y un mes.
        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&periodo=t4')->assertOk()->assertSee('4.º trimestre')->assertSee('120 €');
        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&periodo=12')->assertOk()->assertSee('Diciembre 2026')->assertSee('−10 €')->assertSee('No hay recibos');
        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&periodo=xx')->assertOk()->assertSee('Año 2026');

        $this->actingAs($this->admin)->get('/admin/informes?anio=2026&export=xlsx')->assertOk()->assertHeader('content-disposition');
        $pdf = $this->actingAs($this->admin)->get('/admin/informes/recibos.pdf?anio=2026&periodo=10');
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($this->admin)->from('/admin/informes')->get('/admin/informes/recibos.pdf?anio=2026&periodo=01')->assertRedirect('/admin/informes')->assertSessionHas('error');

        $this->actingAs($this->family)->get('/admin/informes')->assertForbidden();
        $this->actingAs($this->family)->get('/admin/papelera')->assertForbidden();
    }
}
